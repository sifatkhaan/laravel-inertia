<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Support\CleanImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Home page banners (step 6.1). A banner links only inside the site or to an https address; pictures are stored
 * as clean copies. Needs "manage content"; changes are in the activity log.
 */
class BannerController extends Controller
{
    public function index()
    {
        return inertia('Admin/Banners', [
            'max' => Banner::MAX,
            'banners' => Banner::orderBy('sort_order')->orderByDesc('id')->get()->map(fn (Banner $b) => [
                'id' => $b->id, 'title' => $b->title, 'title_bn' => $b->title_bn, 'subtitle' => $b->subtitle, 'subtitle_bn' => $b->subtitle_bn,
                'link_url' => $b->link_url, 'button_text' => $b->button_text, 'button_text_bn' => $b->button_text_bn,
                'image_url' => $b->imageUrl(), 'sort_order' => $b->sort_order, 'is_active' => $b->is_active,
                'starts_at' => $b->starts_at?->format('Y-m-d\TH:i'), 'ends_at' => $b->ends_at?->format('Y-m-d\TH:i'),
                'showing' => Banner::showing()->whereKey($b->id)->exists(),
            ]),
        ]);
    }

    public function store(Request $request)
    {
        abort_if(Banner::count() >= Banner::MAX, 422, __('Up to :count banners.', ['count' => Banner::MAX]));
        $data = $request->validate($this->rules(true));
        $data['image'] = CleanImage::store($request->file('image'), 'banners');
        $data['sort_order'] ??= 0;
        Banner::create($data);

        return back()->with('success', __('Banner added.'));
    }

    public function update(Request $request, Banner $banner)
    {
        $data = $request->validate($this->rules(false));
        if ($request->hasFile('image')) {
            $old = $banner->image;
            $data['image'] = CleanImage::store($request->file('image'), 'banners');
            $old && Storage::disk('public')->delete($old);
        } else {
            unset($data['image']);
        }
        $data['sort_order'] ??= 0;
        $banner->update($data);

        return back()->with('success', __('Banner saved.'));
    }

    public function destroy(Banner $banner)
    {
        $banner->image && Storage::disk('public')->delete($banner->image);
        $banner->delete();

        return back()->with('success', __('Banner removed.'));
    }

    private function rules(bool $new): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'title_bn' => ['nullable', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'subtitle_bn' => ['nullable', 'string', 'max:200'],
            // A path on this site (/shop?...) or a full https address; never javascript: or data:.
            'link_url' => ['nullable', 'string', 'max:255', 'regex:#^(/(?!/)[^\s]*|https://[^\s]+)$#'],
            'button_text' => ['nullable', 'string', 'max:40'],
            'button_text_bn' => ['nullable', 'string', 'max:40'],
            'image' => [$new ? 'required' : 'nullable', 'file', 'image', 'mimes:jpeg,png,webp', 'max:8192', 'dimensions:min_width=1000,min_height=350'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:99'],
            'is_active' => ['required', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ];
    }
}
