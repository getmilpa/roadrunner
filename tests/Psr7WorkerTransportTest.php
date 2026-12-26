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
use Milpa\RoadRunner\Psr7WorkerTransport;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

/** Exercise the optional Spiral bridge without loading a vendor-specific worker library. */
final class Psr7WorkerTransportTest extends TestCase
{
    public function testForwardsRequestsResponsesAndWorkerErrors(): void
    {
        $request = new ServerRequest('GET', '/');
        $response = new Response(201);
        $worker = new Psr7WorkerDouble($request);
        $transport = new Psr7WorkerTransport($worker);

        self::assertSame($request, $transport->waitRequest());
        $transport->respond($response);
        $transport->error('reset failed');
        self::assertSame([$response], $worker->getWorker()->responses());
        self::assertSame(['reset failed'], $worker->getWorker()->errors());
        self::assertNull($transport->waitRequest());
    }

    public function testDirectErrorReporterIsAlsoSupported(): void
    {
        $worker = new InMemoryWorkerTransport([]);
        (new Psr7WorkerTransport($worker))->error('stop');
        self::assertSame(['stop'], $worker->errors());
    }

    public function testMinimalWorkerNeedsNoErrorChannelAndMustReturnRequestsOrNull(): void
    {
        $worker = new class () {
            public function waitRequest(): false
            {
                return false;
            }

            public function respond(ResponseInterface $response): void
            {
            }
        };
        $transport = new Psr7WorkerTransport($worker);
        $transport->error('stop');
        $this->expectException(\UnexpectedValueException::class);
        $transport->waitRequest();
    }

    public function testRejectsMissingWaitBeforeStarting(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Psr7WorkerTransport(new \stdClass());
    }

    public function testRejectsMissingResponderBeforeAcceptingARequest(): void
    {
        $worker = new class () {
            public function waitRequest(): never
            {
                throw new \LogicException('Must validate the responder before waiting.');
            }
        };
        $this->expectException(\InvalidArgumentException::class);
        new Psr7WorkerTransport($worker);
    }
}
