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

Create a dedicated opt-in entrypoint (for example `bin/rr-worker.php`) without modifying `public/index.php` or `public/worker.php`:

```php
use Milpa\RequestScope\ScopeManager;
use Milpa\RoadRunner\CallableWorkerTransport;
use Milpa\RoadRunner\RoadRunnerLoop;
use Milpa\RoadRunner\WorkerLoopConfig;

$transport = new CallableWorkerTransport(
    wait: static fn () => $psr7Worker->waitRequest(),
    respond: static function ($response) use ($psr7Worker): void {
        $psr7Worker->respond($response);
    },
    error: static function (string $message) use ($psr7Worker): void {
        $psr7Worker->getWorker()->error($message);
    },
);

$loop = new RoadRunnerLoop(
    transport: $transport,
    handler: $psr15Handler,
    scopes: $scopeManager,
    responseFactory: $psr17Factory,
    config: new WorkerLoopConfig(maxRequests: 1000),
);

$report = $loop->run();
```

## Public API

| Class or Interface | Role |
| --- | --- |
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
