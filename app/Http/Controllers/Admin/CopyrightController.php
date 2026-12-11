<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\CopyrightReport;
use App\Services\CopyrightDesk;
use Illuminate\Http\Request;

/**
 * Copyright reports for the team (step 5.2). Needs `handle copyright reports`; suspending the artist also needs
 * `manage artists`. Nobody handles a report about their own work or one they sent.
 */
class CopyrightController extends Controller
{
    public const TABS = ['open', 'investigating', 'closed'];

    public function __construct(private CopyrightDesk $desk) {}

    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'open';
        $statuses = $tab === 'closed' ? [CopyrightReport::UPHELD, CopyrightReport::DISMISSED] : [$tab];
        $rows = CopyrightReport::whereIn('status', $statuses)
            ->with(['artwork' => fn ($q) => $q->with('artist:id,display_name,status', 'media'), 'resolver:id,name', 'handler:id,name'])
            ->orderBy('id', $tab === 'closed' ? 'desc' : 'asc')->paginate(30)->withQueryString()
            ->through(fn (CopyrightReport $r) => [
                'id' => $r->id,
                'number' => 'CR-' . str_pad((string) $r->id, 5, '0', STR_PAD_LEFT),
                'status' => $r->status,
                'action' => $r->action,
                'name' => $r->reporter_name,
                'email' => $r->reporter_email,
                'has_account' => $r->reporter_user_id !== null,
                'claim' => $r->claim,
                'evidence_url' => $r->evidence_url,
                'note' => $r->resolution_note,
                'by' => $r->resolver?->name ?? $r->handler?->name,
                'at' => $r->created_at->toIso8601String(),
                'others' => CopyrightReport::where('artwork_id', $r->artwork_id)->whereKeyNot($r->id)->count(),
                'artwork' => $r->artwork ? [
                    'title' => $r->artwork->translated('title'),
                    'url' => $r->artwork->trashed() ? null : $r->artwork->publicUrl(false),
                    'image_url' => $r->artwork->imageUrl('thumb'),
                    'status' => $r->artwork->status?->value,
                    'artist' => $r->artwork->artist?->display_name,
                    'artist_status' => $r->artwork->artist?->status?->value,
                ] : null,
            ]);

        return inertia('Admin/Copyright/Index', [
            'tab' => $tab,
            'rows' => $rows,
            'open' => CopyrightReport::where('status', CopyrightReport::OPEN)->count(),
            'canSuspend' => $request->user()->can(Permission::ManageArtists->value),
        ]);
    }

    public function investigate(Request $request, CopyrightReport $report)
    {
        $this->desk->investigate($report, $request->user());

        return back()->with('success', __('Marked as being looked into.'));
    }

    public function uphold(Request $request, CopyrightReport $report)
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:500'], 'suspend' => ['boolean']]);
        $this->desk->uphold($report, $request->user(), strip_tags($data['note']), (bool) ($data['suspend'] ?? false));

        return back()->with('success', __('The artwork is off the shop. The artist and the reporter were told.'));
    }

    public function dismiss(Request $request, CopyrightReport $report)
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:500']]);
        $this->desk->dismiss($report, $request->user(), strip_tags($data['note']));

        return back()->with('success', __('Report closed. The reporter was told.'));
    }
}
