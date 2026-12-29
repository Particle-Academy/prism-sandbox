<?php

declare(strict_types=1);

namespace App\Parity;

use DateTimeImmutable;
use Illuminate\Contracts\Cache\Repository;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Collects the parity snapshot when the scheduled collection did not: there is
 * no snapshot, it is older than the schedule allows, or a source in it could
 * not be read.
 *
 * Asked by a page view, but the work runs after the response is sent, and at
 * most once an hour for the whole site. So a view is never slower for it, and
 * no number of views can spend the sources' rate limit.
 */
final class OverdueCollection
{
    /** The schedule collects every six hours; this leaves it time to finish. */
    public const MAX_AGE_MINUTES = 390;

    public const MIN_INTERVAL_MINUTES = 60;

    private const CLAIM = 'parity-dashboard-collection';

    public function __construct(
        private readonly SnapshotStore $store,
        private readonly SnapshotBuilder $builder,
        private readonly Repository $cache,
    ) {}

    /** @param  array<string, mixed>|null  $snapshot  what the page is showing */
    public function startIfDue(?array $snapshot, DateTimeImmutable $now): void
    {
        if (! config('parity.collect_when_overdue') || ! $this->isDue($snapshot, $now)) {
            return;
        }

        // `add` answers true to one caller only, until the interval is over.
        if ($this->cache->add(self::CLAIM, true, self::MIN_INTERVAL_MINUTES * 60)) {
            defer(fn (): array => $this->store->write($this->builder->build(now()->toDateTimeImmutable())));
        }
    }

    /** @param  array<string, mixed>|null  $snapshot */
    private function isDue(?array $snapshot, DateTimeImmutable $now): bool
    {
        try {
            $collected = new DateTimeImmutable((string) ($snapshot['generated_at'] ?? 'missing'));
        } catch (Throwable) {
            return true;
        }

        if ($now->getTimestamp() - $collected->getTimestamp() > self::MAX_AGE_MINUTES * 60) {
            return true;
        }

        foreach (SnapshotStore::SECTIONS as $path) {
            if (data_get($snapshot, [...$path, 'status']) !== 'ok') {
                return true;
            }
        }

        return false;
    }
}
