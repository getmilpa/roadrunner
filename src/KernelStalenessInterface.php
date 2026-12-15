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

/**
 * Optional kernel staleness probe matching FrankenPHP worker semantics (`decisions/0505`, `0506`, `0512`).
 *
 * When code or config changes on disk:
 * - if `nextBootFails()` is `null`, the loop exits cleanly so RoadRunner starts a fresh worker;
 * - if `nextBootFails()` returns an error string, the worker stays alive answering `503` instead of crash-looping.
 */
interface KernelStalenessInterface
{
    /**
     * Returns a short reason when code or config changed since this worker booted, or `null` when fresh.
     */
    public function staleReason(): ?string;

    /**
     * Probes whether a clean boot of the current app fails, returning the error reason or `null` when bootable.
     */
    public function nextBootFails(): ?string;
}
