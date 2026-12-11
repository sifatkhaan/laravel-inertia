<?php

namespace App\Http\Controllers;

use App\Models\Blog;
use App\Support\CleanImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * The journal. Posts are plain text (shown as text, never as HTML). Writing, changing and removing posts needs
 * "manage content" (step 6.1); cover pictures are stored as clean copies.
 */
class BlogController extends Controller
{
    public function blogs()
    {
        $blogs = Blog::latest()->paginate(4);
        return inertia('Blog', ['blogs' => $blogs]);
    }

    /** The team's list of posts. */
    public function manage()
    {
        return inertia('Admin/Blogs', [
            'posts' => Blog::latest()->paginate(20)->through(fn (Blog $b) => [
                'id' => $b->id, 'title' => $b->title, 'image_url' => $b->image ? Storage::disk('public')->url($b->image) : null,
                'created_at' => $b->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function create()
    {
        return inertia('Create', ['blog' => null]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules(true));
        $data['image'] = CleanImage::store($request->file('image'), 'blog', 1600);
        Blog::create($data);

        return redirect()->route('blogs.create')->with('message', __('Post published.'));
    }

    public function edit(Blog $blog)
    {
        return inertia('Create', ['blog' => [
            'id' => $blog->id, 'title' => $blog->title, 'body' => $blog->body,
            'image_url' => $blog->image ? Storage::disk('public')->url($blog->image) : null,
        ]]);
    }

    public function update(Request $request, Blog $blog)
    {
        $data = $request->validate($this->rules(false));
        if ($request->hasFile('image')) {
            $old = $blog->image;
            $data['image'] = CleanImage::store($request->file('image'), 'blog', 1600);
            $old && Storage::disk('public')->delete($old);
        } else {
            unset($data['image']);
        }
        $blog->update($data);

        return redirect()->route('admin.blogs.index')->with('success', __('Post saved.'));
    }

    public function destroy(Blog $blog)
    {
        $blog->image && Storage::disk('public')->delete($blog->image);
        $blog->delete();
        activity()->causedBy(request()->user())->event('deleted')->withProperties(['blog_id' => $blog->id, 'title' => $blog->title])->log('Journal post removed');

        return back()->with('success', __('Post removed.'));
    }

    public function show(Blog $blog)
    {
        return inertia('Show', ['blog' => $blog])->withViewData('seo', \App\Support\Seo::make([
            'title' => $blog->title,
            'description' => \App\Support\Seo::text($blog->body ?? null),
            'image' => $blog->image ? '/storage/' . ltrim($blog->image, '/') : null,
            'url' => route('blogs.show', $blog),
            'type' => 'article',
        ]));
    }

    private function rules(bool $new): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'image' => [$new ? 'required' : 'nullable', 'file', 'image', 'mimes:jpeg,png,jpg,webp', 'max:10240'],
            'body' => ['required', 'string', 'max:50000'],
        ];
    }
}
