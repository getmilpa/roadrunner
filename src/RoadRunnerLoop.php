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

namespace Milpa\RoadRunner;

use Milpa\RequestScope\RequestScopeMiddleware;
use Milpa\RequestScope\ScopeIdentity;
use Milpa\RequestScope\ScopeManager;
use Milpa\RequestScope\ScopeResetException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Persistent RoadRunner PSR-7 and PSR-15 worker loop composed over `milpa/request-scope` (`9b`).
 *
 * Enforces:
 * - isolated per-request scope and guaranteed `finally` teardown across every request on the PID;
 * - immediate worker exit on {@see ScopeResetException} so RoadRunner recycles dirty state instead of leaking;
 * - FrankenPHP-equivalent staleness handling (`307` retry when bootable, `503` fail-closed when boot fails);
 * - zero changes to classic PHP (`public/index.php`) or FrankenPHP (`public/worker.php`) entrypoints.
 */
final readonly class RoadRunnerLoop
{
    /** @var (\Closure(ServerRequestInterface): ScopeIdentity)|null */
    private ?\Closure $identityResolver;

    /**
     * @param (callable(ServerRequestInterface): ScopeIdentity)|null $identityResolver
     */
    public function __construct(
        private WorkerTransportInterface $transport,
        private RequestHandlerInterface $handler,
        private ScopeManager $scopes,
        private ResponseFactoryInterface $responseFactory,
        private ?KernelStalenessInterface $staleness = null,
        ?callable $identityResolver = null,
        private WorkerLoopConfig $config = new WorkerLoopConfig(),
    ) {
        $this->identityResolver = $identityResolver === null ? null : \Closure::fromCallable($identityResolver);
    }

    /**
     * Runs the persistent request loop until shutdown, max-requests cap, kernel staleness, or dirty reset.
     */
    public function run(): WorkerRunReport
    {
        if (!$this->config->enabled) {
            return new WorkerRunReport(0, WorkerStopReason::Disabled);
        }

        $middleware = new RequestScopeMiddleware($this->scopes, $this->identityResolver);
        $handled = 0;

        while (($request = $this->transport->waitRequest()) !== null) {
            $stalePre = $this->staleness?->staleReason();
            if ($stalePre !== null) {
                $broken = $this->staleness->nextBootFails();
                if ($broken === null) {
                    $this->transport->respond($this->retryRedirect($request));

                    return new WorkerRunReport($handled, WorkerStopReason::KernelStale, $stalePre);
                }

                $this->transport->respond($this->serviceUnavailable($broken));

                continue;
            }

            try {
                $response = $middleware->process($request, $this->handler);
                $this->transport->respond($response);
            } catch (ScopeResetException $resetError) {
                $this->transport->error($resetError->getMessage());
                ++$handled;

                return new WorkerRunReport($handled, WorkerStopReason::ScopeResetFailed, $resetError->getMessage());
            } catch (\Throwable $failure) {
                $this->transport->respond($this->internalError($failure));
            }

            ++$handled;
            if ($this->config->gcBetweenRequests) {
                gc_collect_cycles();
            }

            $stalePost = $this->staleness?->staleReason();
            if ($stalePost !== null && $this->staleness->nextBootFails() === null) {
                return new WorkerRunReport($handled, WorkerStopReason::KernelStale, $stalePost);
            }

            if ($this->config->maxRequests > 0 && $handled >= $this->config->maxRequests) {
                return new WorkerRunReport($handled, WorkerStopReason::MaxRequestsReached);
            }
        }

        return new WorkerRunReport($handled, WorkerStopReason::GracefulShutdown);
    }

    /**
     * Builds a 307 redirect preserving method and body so the client retries on a fresh worker.
     */
    private function retryRedirect(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responseFactory->createResponse(307)
            ->withHeader('Location', (string) $request->getUri())
            ->withHeader('Cache-Control', 'no-store');
    }

    /**
     * Builds a fail-closed 503 response while redacting internal boot diagnostics when debug is off.
     */
    private function serviceUnavailable(string $reason): ResponseInterface
    {
        $response = $this->responseFactory->createResponse(503)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store');
        $body = [
            'ok' => false,
            'error' => 'worker_boot_failed',
            'message' => $this->config->debug ? $reason : 'Application reload failed; service temporarily unavailable.',
        ];
        $response->getBody()->write(json_encode($body, \JSON_THROW_ON_ERROR));

        return $response;
    }

    /**
     * Builds a safe 500 JSON error response after RequestScope teardown already cleared request state.
     */
    private function internalError(\Throwable $failure): ResponseInterface
    {
        $response = $this->responseFactory->createResponse(500)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store');
        $body = [
            'ok' => false,
            'error' => 'internal_server_error',
            'message' => $this->config->debug ? $failure->getMessage() : 'Internal server error.',
        ];
        $response->getBody()->write(json_encode($body, \JSON_THROW_ON_ERROR));

        return $response;
    }
}
