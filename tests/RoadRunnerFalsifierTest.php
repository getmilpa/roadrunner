<?php

/**
 * This file is part of milpa/roadrunner — opt-in RoadRunner PSR-7/15 worker loop over milpa/request-scope.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/roadrunner
 */

declare(strict_types=1);

namespace Milpa\RoadRunner\Tests;

use Milpa\RequestScope\CurrentScope;
use Milpa\RequestScope\RequestScope;
use Milpa\RequestScope\ResettableInterface;
use Milpa\RequestScope\ScopeIdentity;
use Milpa\RequestScope\ScopeManager;
use Milpa\RoadRunner\CallableWorkerTransport;
use Milpa\RoadRunner\InMemoryWorkerTransport;
use Milpa\RoadRunner\KernelStalenessInterface;
use Milpa\RoadRunner\RoadRunnerLoop;
use Milpa\RoadRunner\WorkerLoopConfig;
use Milpa\RoadRunner\WorkerStopReason;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * F4.3 falsifier and contract tests for RoadRunner persistent worker adapter (`decisions/0649`, row `9c`).
 *
 * Proves:
 * 1. Persistent worker loop isolates Tenant A (which crashes mid-request) from Tenant B on the SAME PID
 *    via `milpa/request-scope`, returning 500 for Tenant A and clean 200 with zero state leakage for Tenant B.
 * 2. Dirty scope teardown (`ScopeResetException`) immediately halts the worker (`ScopeResetFailed`) and
 *    reports to RoadRunner instead of serving the next tenant on corrupted state.
 * 3. FrankenPHP-equivalent staleness handling: bootable stale kernel answers `307` + exits (`KernelStale`),
 *    while broken next boot answers `503` (redacted when `debug: false`) without crash-looping.
 * 4. Max-requests cap, disabled zero-cost mode, and `CallableWorkerTransport` bridge behave deterministically.
 */
final class RoadRunnerFalsifierTest extends TestCase
{
    public function testMidRequestCrashInTenantALeaksZeroStateIntoTenantBOnSameWorker(): void
    {
        $factory = new Psr17Factory();
        $mutable = new class () implements ResettableInterface {
            /** @var list<string> */
            public array $seen = [];

            public function reset(): void
            {
                $this->seen = [];
            }
        };

        $scopes = (new ScopeManager())->registerResettable($mutable, 'mutable');
        $transport = new InMemoryWorkerTransport([
            (new ServerRequest('POST', '/a'))->withAttribute('tenant', 'alpha')->withAttribute('boom', true),
            (new ServerRequest('GET', '/b'))->withAttribute('tenant', 'beta'),
        ]);

        $handler = new class ($mutable) implements RequestHandlerInterface {
            public function __construct(private readonly object $mutable)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $tenant = CurrentScope::identity()->tenantId ?? 'none';
                \assert(property_exists($this->mutable, 'seen'));
                $this->mutable->seen[] = $tenant;

                if ($request->getAttribute('boom') === true) {
                    throw new \RuntimeException('alpha exploded');
                }

                $scope = $request->getAttribute(RequestScope::class);
                \assert($scope instanceof RequestScope);

                return new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'tenant' => $tenant,
                    'seen' => $this->mutable->seen,
                    'scope_id' => $scope->id(),
                ], \JSON_THROW_ON_ERROR));
            }
        };

        $loop = new RoadRunnerLoop(
            transport: $transport,
            handler: $handler,
            scopes: $scopes,
            responseFactory: $factory,
            identityResolver: static fn (ServerRequestInterface $r): ScopeIdentity => new ScopeIdentity(
                tenantId: \is_string($r->getAttribute('tenant')) ? $r->getAttribute('tenant') : null,
            ),
            config: new WorkerLoopConfig(debug: false),
        );

        $report = $loop->run();
        self::assertSame(2, $report->handledRequests);
        self::assertSame(WorkerStopReason::GracefulShutdown, $report->stopReason);
        self::assertCount(2, $transport->responses());
        self::assertSame([], $transport->errors());

        // Tenant A got redacted 500 (debug=false).
        self::assertSame(500, $transport->responses()[0]->getStatusCode());
        self::assertStringNotContainsString('alpha exploded', (string) $transport->responses()[0]->getBody());

        // Tenant B saw ZERO state from Tenant A!
        self::assertSame(200, $transport->responses()[1]->getStatusCode());
        /** @var array{tenant: string, seen: list<string>} $b */
        $b = json_decode((string) $transport->responses()[1]->getBody(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('beta', $b['tenant']);
        self::assertSame(['beta'], $b['seen']);
        self::assertSame([], $mutable->seen);
    }

    public function testScopeResetFailureImmediatelyExitsWorkerForRecycleBeforeServingNextTenant(): void
    {
        $factory = new Psr17Factory();
        $broken = new class () implements ResettableInterface {
            public function reset(): void
            {
                throw new \RuntimeException('dirty connection pool');
            }
        };

        $scopes = (new ScopeManager())->registerResettable($broken, 'pool');
        $transport = new InMemoryWorkerTransport([
            new ServerRequest('GET', '/first'),
            new ServerRequest('GET', '/second-must-never-run'),
        ]);
        $handlerCalls = 0;
        $handler = new class ($handlerCalls) implements RequestHandlerInterface {
            public function __construct(private int &$calls)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                ++$this->calls;

                return new Response(200, [], 'ok');
            }
        };

        $loop = new RoadRunnerLoop($transport, $handler, $scopes, $factory);
        $report = $loop->run();

        self::assertSame(1, $report->handledRequests);
        self::assertSame(1, $handlerCalls, 'second tenant request MUST NOT execute on dirty worker');
        self::assertSame(WorkerStopReason::ScopeResetFailed, $report->stopReason);
        self::assertNotNull($report->detail);
        self::assertCount(1, $transport->errors());
    }

    public function testStalenessAnswers307OnBootableChangeAnd503OnBrokenBoot(): void
    {
        $factory = new Psr17Factory();
        $ok = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200, [], 'fresh');
            }
        };

        // Pre-request stale + broken boot -> 503 redacted (debug=false), then recovered -> 307 + exit!
        $state = ['stale' => 'config/plugins.php', 'bootFail' => 'syntax error in secret.php'];
        $staleness = new class ($state) implements KernelStalenessInterface {
            /** @param array{stale: ?string, bootFail: ?string} $state */
            public function __construct(private array &$state)
            {
            }

            public function staleReason(): ?string
            {
                return $this->state['stale'];
            }

            public function nextBootFails(): ?string
            {
                $fail = $this->state['bootFail'];
                // Recover after first broken probe so second request gets 307 and exits cleanly.
                $this->state['bootFail'] = null;

                return $fail;
            }
        };

        $transport = new InMemoryWorkerTransport([
            new ServerRequest('GET', '/dashboard'),
            new ServerRequest('GET', '/dashboard'),
        ]);

        $loop = new RoadRunnerLoop($transport, $ok, new ScopeManager(), $factory, $staleness, config: new WorkerLoopConfig(debug: false));
        $report = $loop->run();

        self::assertSame(0, $report->handledRequests);
        self::assertSame(WorkerStopReason::KernelStale, $report->stopReason);
        self::assertSame('config/plugins.php', $report->detail);
        self::assertCount(2, $transport->responses());
        self::assertSame(503, $transport->responses()[0]->getStatusCode());
        self::assertStringNotContainsString('secret.php', (string) $transport->responses()[0]->getBody());
        self::assertSame(307, $transport->responses()[1]->getStatusCode());
        self::assertSame('/dashboard', $transport->responses()[1]->getHeaderLine('Location'));

        // Post-request staleness after handling 1 request exits cleanly.
        $postCalls = 0;
        $postStale = new class ($postCalls) implements KernelStalenessInterface {
            public function __construct(private int &$calls)
            {
            }

            public function staleReason(): ?string
            {
                ++$this->calls;

                return $this->calls >= 2 ? 'config/operations.php' : null;
            }

            public function nextBootFails(): ?string
            {
                return null;
            }
        };
        $t2 = new InMemoryWorkerTransport([new ServerRequest('POST', '/mutate'), new ServerRequest('GET', '/after')]);
        $r2 = (new RoadRunnerLoop($t2, $ok, new ScopeManager(), $factory, $postStale))->run();
        self::assertSame(1, $r2->handledRequests);
        self::assertSame(WorkerStopReason::KernelStale, $r2->stopReason);
    }

    public function testMaxRequestsDisabledModeCallableTransportAndConfigValidation(): void
    {
        $factory = new Psr17Factory();
        $ok = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200, [], 'ok');
            }
        };

        // Disabled loop exits immediately without touching transport.
        $disabledTransport = new InMemoryWorkerTransport([new ServerRequest('GET', '/never')]);
        $disabledReport = (new RoadRunnerLoop($disabledTransport, $ok, new ScopeManager(), $factory, config: new WorkerLoopConfig(enabled: false)))->run();
        self::assertSame(0, $disabledReport->handledRequests);
        self::assertSame(WorkerStopReason::Disabled, $disabledReport->stopReason);

        // Max-requests cap stops after 1 request even with 2 queued.
        $queue = [new ServerRequest('GET', '/1'), new ServerRequest('GET', '/2')];
        $emitted = [];
        $reportedErrors = [];
        $callableTransport = new CallableWorkerTransport(
            wait: static function () use (&$queue): ?ServerRequestInterface {
                return array_shift($queue);
            },
            respond: static function (ResponseInterface $res) use (&$emitted): void {
                $emitted[] = $res;
            },
            error: static function (string $msg) use (&$reportedErrors): void {
                $reportedErrors[] = $msg;
            },
        );
        $callableTransport->error('probe');
        self::assertSame(['probe'], $reportedErrors);

        $capped = (new RoadRunnerLoop(
            $callableTransport,
            $ok,
            new ScopeManager(),
            $factory,
            config: new WorkerLoopConfig(maxRequests: 1, gcBetweenRequests: false),
        ))->run();
        self::assertSame(1, $capped->handledRequests);
        self::assertSame(WorkerStopReason::MaxRequestsReached, $capped->stopReason);
        self::assertCount(1, $emitted);

        $this->expectException(\InvalidArgumentException::class);
        new WorkerLoopConfig(maxRequests: -1);
    }
}
