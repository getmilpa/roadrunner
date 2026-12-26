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
use Milpa\RoadRunner\KernelStalenessInterface;
use Milpa\RoadRunner\RoadRunnerWorker;
use Milpa\RoadRunner\WorkerLoopConfig;
use Milpa\RoadRunner\WorkerStopReason;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Observe persistent state and request-local data independently across a single worker run. */
final class RoadRunnerWorkerTest extends TestCase
{
    #[TestWith([null], 'five successful requests')]
    #[TestWith([3], 'third request throws')]
    public function testOneWorkerKeepsItsCounterAndResetsEveryRequest(?int $failAt): void
    {
        $tenants = ['red', 'blue', 'green', 'yellow', 'orange'];
        $worker = new Psr7WorkerDouble(...array_map(
            static fn (string $tenant): ServerRequestInterface => (new ServerRequest('GET', '/'))->withAttribute('tenant', $tenant),
            $tenants,
        ));
        $handler = new class ($failAt) implements RequestHandlerInterface, ResettableInterface {
            public int $count = 0;
            public int $resets = 0;
            public ?string $tenant = null;

            /** @var list<array{int, ?string, ?string, mixed, bool}> */
            public array $observations = [];

            /** @var list<RequestScope> */
            public array $scopes = [];

            public function __construct(private readonly ?int $failAt)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $scope = CurrentScope::current();
                $this->scopes[] = $scope;
                $this->observations[] = [
                    ++$this->count,
                    $scope->identity()->tenantId,
                    $this->tenant,
                    $scope->attribute('last'),
                    $request->getAttribute(RequestScope::class) === $scope,
                ];
                $this->tenant = $scope->identity()->tenantId;
                $scope->setAttribute('last', $this->tenant);
                if ($this->count === $this->failAt) {
                    throw new \RuntimeException('private tenant failure');
                }

                return new Response(200, [], (string) $this->count);
            }

            public function reset(): void
            {
                ++$this->resets;
                $this->tenant = null;
            }
        };

        $report = RoadRunnerWorker::serve(
            $worker,
            $handler,
            new Psr17Factory(),
            identityResolver: static fn (ServerRequestInterface $request): ScopeIdentity => new ScopeIdentity(
                tenantId: $request->getAttribute('tenant'),
            ),
        );

        self::assertSame(WorkerStopReason::GracefulShutdown, $report->stopReason);
        self::assertSame(5, $report->handledRequests);
        self::assertSame(6, $worker->waits);
        self::assertSame(5, $handler->resets);
        self::assertNull($handler->tenant);
        self::assertFalse(CurrentScope::isActive());
        self::assertSame([], $worker->getWorker()->errors());
        $responses = $worker->getWorker()->responses();
        self::assertCount(5, $responses);
        self::assertCount(5, array_unique(array_map(spl_object_id(...), $handler->scopes)));
        foreach ($tenants as $i => $tenant) {
            self::assertSame([$i + 1, $tenant, null, null, true], $handler->observations[$i]);
            self::assertTrue($handler->scopes[$i]->isClosed());
            if ($i + 1 === $failAt) {
                self::assertSame(500, $responses[$i]->getStatusCode());
                self::assertStringNotContainsString('private tenant failure', (string) $responses[$i]->getBody());
            } else {
                self::assertSame(200, $responses[$i]->getStatusCode());
                self::assertSame((string) ($i + 1), (string) $responses[$i]->getBody());
            }
        }
    }

    public function testNoRequestStopsCleanlyWithoutDispatching(): void
    {
        $worker = new Psr7WorkerDouble();
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');
        $report = RoadRunnerWorker::serve($worker, $handler, new Psr17Factory());
        self::assertSame(WorkerStopReason::GracefulShutdown, $report->stopReason);
        self::assertSame(0, $report->handledRequests);
        self::assertSame(1, $worker->waits);
        self::assertSame([], $worker->getWorker()->responses());
        self::assertSame([], $worker->getWorker()->errors());
    }

    public function testDirtyTeardownReportsOnceAndLeavesTheNextRequestForAnotherWorker(): void
    {
        $worker = new Psr7WorkerDouble(new ServerRequest('GET', '/first'), new ServerRequest('GET', '/second'));
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())->method('handle')->willReturn(new Response());
        $scopes = (new ScopeManager())->registerResetHook('dirty', static function (): never {
            throw new \RuntimeException('reset failed');
        });
        $report = RoadRunnerWorker::serve($worker, $handler, new Psr17Factory(), $scopes);
        self::assertSame(WorkerStopReason::ScopeResetFailed, $report->stopReason);
        self::assertSame(1, $report->handledRequests);
        self::assertSame(1, $worker->waits);
        self::assertSame(1, $scopes->completedRuns());
        self::assertFalse(CurrentScope::isActive());
        self::assertNotNull($report->detail);
        self::assertStringContainsString('hook:dirty', $report->detail);
        self::assertSame([$report->detail], $worker->getWorker()->errors());
        self::assertSame([], $worker->getWorker()->responses());
    }

    public function testStaleKernelIsCheckedBeforeServing(): void
    {
        $worker = new Psr7WorkerDouble(new ServerRequest('GET', '/reload'));
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');
        $stale = $this->createStub(KernelStalenessInterface::class);
        $stale->method('staleReason')->willReturn('changed');
        $stale->method('nextBootFails')->willReturn(null);

        $report = RoadRunnerWorker::serve($worker, $handler, new Psr17Factory(), staleness: $stale);
        self::assertSame(WorkerStopReason::KernelStale, $report->stopReason);
        self::assertSame(0, $report->handledRequests);
        self::assertSame(307, $worker->getWorker()->responses()[0]->getStatusCode());
    }

    public function testExplicitManagerOwnsRegistrationAndConfigLimitsTheLoop(): void
    {
        $worker = new Psr7WorkerDouble(new ServerRequest('GET', '/1'), new ServerRequest('GET', '/2'));
        $handler = $this->createMockForIntersectionOfInterfaces([RequestHandlerInterface::class, ResettableInterface::class]);
        self::assertInstanceOf(RequestHandlerInterface::class, $handler);
        self::assertInstanceOf(ResettableInterface::class, $handler);
        $handler->expects(self::once())->method('handle')->willReturn(new Response());
        $handler->expects(self::once())->method('reset');
        $scopes = (new ScopeManager())->registerResettable($handler, 'registered');
        $report = RoadRunnerWorker::serve($worker, $handler, new Psr17Factory(), $scopes, config: new WorkerLoopConfig(maxRequests: 1));
        self::assertSame(WorkerStopReason::MaxRequestsReached, $report->stopReason);
        self::assertSame(1, $report->handledRequests);
        self::assertSame(1, $scopes->resettableCount());
        self::assertSame(1, $worker->waits);
    }
}
