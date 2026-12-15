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

/**
 * Deterministic termination reason returned by {@see RoadRunnerLoop::run()}.
 */
enum WorkerStopReason: string
{
    case GracefulShutdown = 'graceful_shutdown';
    case MaxRequestsReached = 'max_requests_reached';
    case KernelStale = 'kernel_stale';
    case ScopeResetFailed = 'scope_reset_failed';
    case Disabled = 'disabled';
}
