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
 * Immutable run summary returned when {@see RoadRunnerLoop::run()} exits.
 */
final readonly class WorkerRunReport
{
    public function __construct(
        public int $handledRequests,
        public WorkerStopReason $stopReason,
        public ?string $detail = null,
    ) {
    }
}
