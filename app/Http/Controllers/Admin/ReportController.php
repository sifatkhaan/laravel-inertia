<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Reports;
use Illuminate\Http\Request;

/**
 * Money reports for the team (step 5.4). Viewing needs "view reports"; every download also needs the password
 * again and is written to the security log, because the files leave the site.
 */
class ReportController extends Controller
{
    public const EXPORTS = ['sales', 'artists', 'ledger', 'refunds'];

    public function index(Request $request, Reports $reports)
    {
        [$from, $to, $start, $end] = $this->range($request);

        return inertia('Admin/Reports', [
            'from' => $start,
            'to' => $end,
            'maxDays' => Reports::MAX_DAYS,
            'platform' => $reports->platform($from, $to),
            'artists' => $reports->byArtist($from, $to),
        ]);
    }

    public function export(Request $request, Reports $reports, string $kind)
    {
        abort_unless(in_array($kind, self::EXPORTS, true), 404);
        [$from, $to, $start, $end] = $this->range($request);

        activity('security')->causedBy($request->user())->event('report-exported')
            ->withProperties(['report' => $kind, 'from' => $start, 'to' => $end, 'ip' => $request->ip()])
            ->log('Report downloaded');

        return match ($kind) {
            'sales' => $reports->salesCsv($from, $to),
            'artists' => $reports->artistsCsv($from, $to),
            'ledger' => $reports->ledgerCsv($from, $to),
            'refunds' => $reports->refundsCsv($from, $to),
        };
    }

    private function range(Request $request): array
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return Reports::range($request->query('from'), $request->query('to'));
    }
}
