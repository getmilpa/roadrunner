---
name: roadrunner
description: Run a Milpa PSR-15 application under RoadRunner with per-request scope isolation and fail-closed staleness recycling using milpa/roadrunner.
---

# Using `milpa/roadrunner`

`milpa/roadrunner` provides an opt-in RoadRunner PSR-7/PSR-15 worker loop (`Milpa\RoadRunner\*`) built on top of `milpa/request-scope`, leaving `public/index.php` and `public/worker.php` untouched.

## Core Pattern

1. Create a Spiral PSR7Worker or a compatible object with `waitRequest()` and `respond()`.
2. Call `Milpa\RoadRunner\RoadRunnerWorker::serve($worker, $handler, $responseFactory)` from a dedicated script and exit when it returns its `WorkerRunReport`.
3. The default manager registers a handler that implements `ResettableInterface`. For additional stateful services, register all collaborators including the handler on one `Milpa\RequestScope\ScopeManager` and pass it as `scopes`. Pass `identityResolver`, `staleness` and `config` as needed.
4. For custom wiring use `Psr7WorkerTransport` or `CallableWorkerTransport` with `RoadRunnerLoop`.

## Invariants

- Every request executes inside a fresh `RequestScope` whose `finally` teardown runs even on uncaught handler exceptions (`500` returned, zero cross-tenant leakage into the next request).
- If scope teardown throws `ScopeResetException`, the loop reports the error to RoadRunner and exits immediately (`WorkerStopReason::ScopeResetFailed`) so the host recycles the process.
- Stale bootable kernels answer `307` and exit (`WorkerStopReason::KernelStale`); broken boots stay alive answering `503` without exposing internals when `debug: false`.
