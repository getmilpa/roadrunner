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
 * Immutable lifecycle policy for {@see RoadRunnerLoop}.
 */
final readonly class WorkerLoopConfig
{
    public function __construct(
        public int $maxRequests = 0,
        public bool $gcBetweenRequests = true,
        public bool $debug = false,
        public bool $enabled = true,
    ) {
        if ($maxRequests < 0) {
            throw new \InvalidArgumentException('maxRequests must be >= 0 (0 means unlimited).');
        }
    }
}
