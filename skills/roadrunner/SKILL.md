---
name: roadrunner
description: Run a Milpa PSR-15 application under RoadRunner with per-request scope isolation and fail-closed staleness recycling using milpa/roadrunner.
---

# Using `milpa/roadrunner`

`milpa/roadrunner` provides an opt-in RoadRunner PSR-7/PSR-15 worker loop (`Milpa\RoadRunner\*`) built on top of `milpa/request-scope`, leaving `public/index.php` and `public/worker.php` untouched.

## Core Pattern

1. Wrap RoadRunner's PSR-7 worker using `Milpa\RoadRunner\CallableWorkerTransport` (or implement `WorkerTransportInterface`).
2. Share one `Milpa\RequestScope\ScopeManager` with all worker-lived `ResettableInterface` collaborators.
3. Run `Milpa\RoadRunner\RoadRunnerLoop::run()` from a dedicated RoadRunner worker script with `WorkerLoopConfig`.

## Invariants

- Every request executes inside a fresh `RequestScope` whose `finally` teardown runs even on uncaught handler exceptions (`500` returned, zero cross-tenant leakage into the next request).
- If scope teardown throws `ScopeResetException`, the loop reports the error to RoadRunner and exits immediately (`WorkerStopReason::ScopeResetFailed`) so the host recycles the process.
- Stale bootable kernels answer `307` and exit (`WorkerStopReason::KernelStale`); broken boots stay alive answering `503` without exposing internals when `debug: false`.
