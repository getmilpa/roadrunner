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

use Milpa\RequestScope\ResettableInterface;
use Milpa\RequestScope\ScopeIdentity;
use Milpa\RequestScope\ScopeManager;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Bootstrap the persistent PSR-15 loop around a PSR-7 worker. */
final class RoadRunnerWorker
{
    /**
     * The default manager resets a resettable handler after each request.
     * Supply a configured manager to own all reset registrations explicitly.
     *
     * @param (callable(ServerRequestInterface): ScopeIdentity)|null $identityResolver
     */
    public static function serve(
        object $worker,
        RequestHandlerInterface $handler,
        ResponseFactoryInterface $responseFactory,
        ?ScopeManager $scopes = null,
        ?KernelStalenessInterface $staleness = null,
        ?callable $identityResolver = null,
        WorkerLoopConfig $config = new WorkerLoopConfig(),
    ): WorkerRunReport {
        if ($scopes === null) {
            $scopes = new ScopeManager();
            if ($handler instanceof ResettableInterface) {
                $scopes->registerResettable($handler);
            }
        }

        return (new RoadRunnerLoop(
            new Psr7WorkerTransport($worker),
            $handler,
            $scopes,
            $responseFactory,
            $staleness,
            $identityResolver,
            $config,
        ))->run();
    }
}
