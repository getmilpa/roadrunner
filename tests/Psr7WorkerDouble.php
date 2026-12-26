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

use Milpa\RoadRunner\InMemoryWorkerTransport;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Mirror the PSR-7 bridge with a separate underlying worker for fatal errors. */
final class Psr7WorkerDouble
{
    public int $waits = 0;

    private readonly InMemoryWorkerTransport $worker;

    public function __construct(ServerRequestInterface ...$requests)
    {
        $this->worker = new InMemoryWorkerTransport(array_values($requests));
    }

    public function waitRequest(): ?ServerRequestInterface
    {
        ++$this->waits;

        return $this->worker->waitRequest();
    }

    public function respond(ResponseInterface $response): void
    {
        $this->worker->respond($response);
    }

    public function getWorker(): InMemoryWorkerTransport
    {
        return $this->worker;
    }
}
