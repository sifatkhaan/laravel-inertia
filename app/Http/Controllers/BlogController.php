<?php

namespace App\Http\Controllers;

use App\Models\Blog;
use Illuminate\Http\Request;

class BlogController extends Controller
{
    public function blogs()
    {
        $blogs = Blog::latest()->paginate(4);
        return inertia('Blog', ['blogs' => $blogs]);
    }

    public function create()
    {
        return inertia('Create');
    }

    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'image' => ['required', 'image', 'mimes:jpeg,png,jpg,gif', 'max:10048'],
            'body'  => ['required', 'string'],
        ]);

        $validatedData['image'] = $request->file('image')->store('images', 'public');

        Blog::create($validatedData);

        return redirect()->route('blogs.create')->with('message', __('Post published.'));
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
}
