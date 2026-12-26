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

/** Adapt a Spiral PSR7Worker or compatible object without requiring the Spiral package. */
final readonly class Psr7WorkerTransport implements WorkerTransportInterface
{
    /** @var \Closure(): mixed */
    private \Closure $wait;

    /** @var \Closure(ResponseInterface): mixed */
    private \Closure $send;

    /** Validate both sides of the bridge before accepting the first request. */
    public function __construct(private object $worker)
    {
        $wait = [$worker, 'waitRequest'];
        $send = [$worker, 'respond'];
        if (!\is_callable($wait) || !\is_callable($send)) {
            throw new \InvalidArgumentException('A PSR-7 worker must provide callable waitRequest() and respond() methods.');
        }

        $this->wait = \Closure::fromCallable($wait);
        $this->send = \Closure::fromCallable($send);
    }

    /** {@inheritDoc} */
    public function waitRequest(): ?ServerRequestInterface
    {
        $request = ($this->wait)();
        if ($request !== null && !$request instanceof ServerRequestInterface) {
            throw new \UnexpectedValueException('Expected a PSR-7 server request or null on shutdown.');
        }

        return $request;
    }

    /** {@inheritDoc} */
    public function respond(ResponseInterface $response): void
    {
        ($this->send)($response);
    }

    /** Forward errors to Spiral's underlying worker or a compatible direct reporter, when available. */
    public function error(string $message): void
    {
        $getWorker = [$this->worker, 'getWorker'];
        $target = \is_callable($getWorker) ? $getWorker() : $this->worker;
        $report = [$target, 'error'];
        if (\is_object($target) && \is_callable($report)) {
            $report($message);
        }
    }
}
