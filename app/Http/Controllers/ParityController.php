<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Docs\DocsRepository;
use App\Parity\DashboardPresenter;
use App\Parity\OverdueCollection;
use App\Parity\SnapshotStore;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public parity dashboard: language parity, provider capability, provider
 * API drift and protocol coverage.
 *
 * Reads the last snapshot and answers from it alone. A missing snapshot renders
 * as "unknown" everywhere rather than as an empty board, and an overdue one is
 * collected again after the response (OverdueCollection).
 */
final class ParityController extends Controller
{
    public function __invoke(DocsRepository $docs, SnapshotStore $store, DashboardPresenter $presenter, OverdueCollection $overdue): Response
    {
        $snapshot = $store->read();
        $now = now()->toDateTimeImmutable();
        $overdue->startIfDue($snapshot, $now);

        return Inertia::render('Parity', [
            'version' => $docs->version(),
            'dashboard' => $presenter->present($snapshot, $now),
        ]);
    }
}
