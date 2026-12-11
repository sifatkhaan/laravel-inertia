<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Services\ArtistAgreement;
use App\Services\SitePages;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The team edits the site's pages (step 6.1). Needs "manage content" and the password again; every change is in
 * the activity log. Changing the Artist Agreement asks every artist to accept it again.
 */
class PageController extends Controller
{
    public function index()
    {
        return inertia('Admin/Pages/Index', [
            'pages' => Page::orderByRaw('footer_group is null')->orderBy('footer_group')->orderBy('sort_order')->get()
                ->map(fn (Page $p) => [
                    'id' => $p->id, 'slug' => $p->slug, 'title' => $p->title, 'title_bn' => $p->title_bn,
                    'published' => $p->is_published, 'footer' => $p->footer_group, 'updated_at' => $p->updated_at?->toIso8601String(),
                ]),
        ]);
    }

    public function create()
    {
        return inertia('Admin/Pages/Edit', ['page' => null, 'groups' => Page::FOOTER_GROUPS]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('pages', 'slug'), Rule::notIn(SitePages::RESERVED)]] + $this->rules());
        $page = new Page(['slug' => $data['slug']]);
        $this->fill($page, $data, $request);

        return redirect()->route('admin.pages.edit', $page)->with('success', __('Page saved.'));
    }

    public function edit(Page $page)
    {
        return inertia('Admin/Pages/Edit', [
            'page' => $page->only('id', 'slug', 'title', 'title_bn', 'body', 'body_bn', 'footer_group', 'sort_order') + [
                'is_published' => $page->is_published,
                'is_agreement' => $page->slug === ArtistAgreement::DOCUMENT,
                'url' => route('pages.show', $page->slug, false),
            ],
            'groups' => Page::FOOTER_GROUPS,
        ]);
    }

    public function update(Request $request, Page $page)
    {
        $data = $request->validate($this->rules());
        if ($page->slug === ArtistAgreement::DOCUMENT) {
            $data['is_published'] = true; // artists must always be able to read what they signed
        }
        $this->fill($page, $data, $request);

        return back()->with('success', __('Page saved.'));
    }

    /** What the page will look like, made by the same safe Markdown as the real page. */
    public function preview(Request $request)
    {
        $data = $request->validate(['body' => ['nullable', 'string', 'max:60000']]);

        return response()->json(['html' => SitePages::html($data['body'] ?? '')])->header('Cache-Control', 'no-store, private');
    }

    private function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'title_bn' => ['nullable', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:60000'],
            'body_bn' => ['nullable', 'string', 'max:60000'],
            'is_published' => ['required', 'boolean'],
            'footer_group' => ['nullable', Rule::in(Page::FOOTER_GROUPS)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:99'],
        ];
    }

    private function fill(Page $page, array $data, Request $request): void
    {
        $page->fill([
            'title' => $data['title'], 'title_bn' => $data['title_bn'] ?? null,
            'body' => $data['body'], 'body_bn' => $data['body_bn'] ?? null,
            'is_published' => $data['is_published'], 'footer_group' => $data['footer_group'] ?? null, 'sort_order' => $data['sort_order'] ?? 0,
        ]);
        $page->updated_by = $request->user()->id;
        $page->save();
        SitePages::forgetFooter();
    }
}
