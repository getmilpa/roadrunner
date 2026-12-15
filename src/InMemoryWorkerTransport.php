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
 * Deterministic in-memory {@see WorkerTransportInterface} for testing persistent multi-request loops
 * and cross-tenant isolation without spawning a RoadRunner binary.
 */
final class InMemoryWorkerTransport implements WorkerTransportInterface
{
    /** @var list<ServerRequestInterface> */
    private array $requests;

    /** @var list<ResponseInterface> */
    private array $responses = [];

    /** @var list<string> */
    private array $errors = [];

    /**
     * @param list<ServerRequestInterface> $requests
     */
    public function __construct(array $requests)
    {
        $this->requests = $requests;
    }

    /**
     * {@inheritDoc}
     */
    public function waitRequest(): ?ServerRequestInterface
    {
        return array_shift($this->requests);
    }

    /**
     * {@inheritDoc}
     */
    public function respond(ResponseInterface $response): void
    {
        $this->responses[] = $response;
    }

    /**
     * {@inheritDoc}
     */
    public function error(string $message): void
    {
        $this->errors[] = $message;
    }

    /**
     * All PSR-7 responses emitted during the loop, in order.
     *
     * @return list<ResponseInterface>
     */
    public function responses(): array
    {
        return $this->responses;
    }

    /**
     * All fatal worker error strings reported during the loop, in order.
     *
     * @return list<string>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
