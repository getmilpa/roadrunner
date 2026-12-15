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

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Transport port abstracting RoadRunner's PSR-7 worker bridge (`waitRequest` / `respond` / `error`).
 */
interface WorkerTransportInterface
{
    /**
     * Blocks until the next HTTP request arrives from RoadRunner, or returns `null` on graceful shutdown.
     */
    public function waitRequest(): ?ServerRequestInterface;

    /**
     * Sends a PSR-7 response back to the RoadRunner host for the currently active request.
     */
    public function respond(ResponseInterface $response): void;

    /**
     * Reports a fatal worker-level error string to RoadRunner so the host logs and recycles the process.
     */
    public function error(string $message): void;
}
