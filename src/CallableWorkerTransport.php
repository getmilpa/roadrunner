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
 * Thin callback-based {@see WorkerTransportInterface} adapting Spiral's `PSR7Worker` (or any PSR-7 loop)
 * without forcing a hard dependency when running without the RoadRunner binary.
 */
final readonly class CallableWorkerTransport implements WorkerTransportInterface
{
    /** @var \Closure(): ?ServerRequestInterface */
    private \Closure $wait;

    /** @var \Closure(ResponseInterface): void */
    private \Closure $respond;

    /** @var \Closure(string): void */
    private \Closure $error;

    /**
     * @param callable(): ?ServerRequestInterface $wait
     * @param callable(ResponseInterface): void   $respond
     * @param callable(string): void              $error
     */
    public function __construct(callable $wait, callable $respond, callable $error)
    {
        $this->wait = \Closure::fromCallable($wait);
        $this->respond = \Closure::fromCallable($respond);
        $this->error = \Closure::fromCallable($error);
    }

    /**
     * {@inheritDoc}
     */
    public function waitRequest(): ?ServerRequestInterface
    {
        return ($this->wait)();
    }

    /**
     * {@inheritDoc}
     */
    public function respond(ResponseInterface $response): void
    {
        ($this->respond)($response);
    }

    /**
     * {@inheritDoc}
     */
    public function error(string $message): void
    {
        ($this->error)($message);
    }
}
