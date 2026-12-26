<p align="center">
  <a href="https://github.com/getmilpa">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/getmilpa/core/main/art/lockup/milpa-lockup-v-color-dark.svg">
      <img src="https://raw.githubusercontent.com/getmilpa/core/main/art/lockup/milpa-lockup-v-color-light.svg" alt="Milpa" width="300">
    </picture>
  </a>
</p>

# Milpa RoadRunner

> Opt-in **RoadRunner PSR-7 and PSR-15 worker loop** composed directly on **`milpa/request-scope`** — zero cross-tenant leaks across persistent requests, FrankenPHP-equivalent staleness recycling (`307`/`503`), zero edits to classic PHP entrypoints, PHPStan Level 8 clean.

[![CI](https://github.com/getmilpa/roadrunner/actions/workflows/ci.yml/badge.svg)](https://github.com/getmilpa/roadrunner/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/milpa/roadrunner.svg)](https://packagist.org/packages/milpa/roadrunner)
[![PHP](https://img.shields.io/badge/php-%E2%89%A5%208.3-777bb4.svg)](https://www.php.net/)
[![License](https://img.shields.io/badge/license-Apache--2.0-blue.svg)](LICENSE)
[![Docs](https://img.shields.io/badge/docs-API%20reference-blue.svg)](https://getmilpa.github.io/roadrunner/)

## Install

```bash
composer require milpa/roadrunner
```

Or via Milpa's governed capability path:

```bash
php bin/coa capabilities:enable roadrunner --sign
```

## Quick Start

Create a dedicated `bin/rr-worker.php` and point RoadRunner at that script.
This example uses the optional packages `spiral/roadrunner-http` and
`nyholm/psr7`. The application's `config/handler.php` returns a PSR-15 handler.

```php
require __DIR__ . '/../vendor/autoload.php';
$handler = require __DIR__ . '/../config/handler.php';
$factory = new \Nyholm\Psr7\Factory\Psr17Factory();
$worker = new \Spiral\RoadRunner\Http\PSR7Worker(\Spiral\RoadRunner\Worker::create(), $factory, $factory, $factory);
$report = \Milpa\RoadRunner\RoadRunnerWorker::serve($worker, $handler, $factory);
```

The default `ScopeManager` registers a handler that implements
`Milpa\RequestScope\ResettableInterface`. Keep request data in the active
`RequestScope` or clear it in `reset()`. To manage all registrations yourself,
pass `scopes: $scopeManager` with the handler and any stateful collaborators
already registered. Use `identityResolver` to project trusted request
attributes into a `ScopeIdentity`. The optional `staleness` and `config`
parameters customize reloads and worker limits.

Let the script exit when `serve()` returns its `WorkerRunReport`, especially
after `ScopeResetFailed`. Custom transports can still use `RoadRunnerLoop`
directly. Keep classic PHP and FrankenPHP entrypoints unchanged.

## Public API

| Class or Interface | Role |
| --- | --- |
| `Milpa\RoadRunner\RoadRunnerWorker` | Start a worker with `serve($worker, $handler, $responseFactory)` and return its report |
| `Milpa\RoadRunner\Psr7WorkerTransport` | Bridge a PSR-7 worker and its optional error channel |
| `Milpa\RoadRunner\RoadRunnerLoop` | Persistent PSR-7/PSR-15 worker loop over `milpa/request-scope` |
| `Milpa\RoadRunner\WorkerTransportInterface` | Transport contract (`waitRequest`, `respond`, `error`) |
| `Milpa\RoadRunner\CallableWorkerTransport` | Thin callback bridge for Spiral's `PSR7Worker` or custom runtimes |
| `Milpa\RoadRunner\InMemoryWorkerTransport` | Deterministic in-memory transport for multi-request isolation tests |
| `Milpa\RoadRunner\KernelStalenessInterface` | Opt-in staleness and boot-health probe (`307` reload / `503` fail-closed) |
| `Milpa\RoadRunner\WorkerLoopConfig` | Immutable max-requests, GC, debug, and enabled settings |
| `Milpa\RoadRunner\WorkerStopReason` | Deterministic stop reason enum (`GracefulShutdown`, `MaxRequestsReached`, `KernelStale`, `ScopeResetFailed`, `Disabled`) |
| `Milpa\RoadRunner\WorkerRunReport` | Immutable run summary (`handledRequests`, `stopReason`, `detail`) |

## License

Apache-2.0 — see [LICENSE](LICENSE).

Milpa is designed, built, and maintained by **[Rodrigo Vicente - TeamX Agency](https://teamx.agency/?utm_source=github&utm_medium=readme&utm_campaign=milpa&utm_content=roadrunner)**.
