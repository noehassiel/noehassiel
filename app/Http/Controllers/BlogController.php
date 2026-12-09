<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\PostCategory;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class BlogController extends Controller
{
    public function index(): View
    {
        return $this->list();
    }

    public function category(PostCategory $category): View
    {
        return $this->list($category);
    }

    /**
     * Drafts and scheduled posts are hidden from the public, but the admin can open them to review before publishing.
     */
    public function show(Post $post): View
    {
        abort_unless($post->isPublished() || Gate::allows('access-admin'), 404);

        return view('blog.show', [
            'post' => $post->load('category', 'translationOf', 'translations'),
            'related' => Post::query()
                ->published()
                ->whereKeyNot($post->id)
                ->where('locale', $post->locale)
                ->when($post->post_category_id, fn ($query) => $query->where('post_category_id', $post->post_category_id))
                ->latest('published_at')
                ->limit(2)
                ->get(),
        ]);
    }

    private function list(?PostCategory $category = null): View
    {
        return view('blog.index', [
            'category' => $category,
            'posts' => Post::query()
                ->published()
                ->with([
                    'category',
                    'translationOf' => fn ($query) => $query->published(),
                    'translations' => fn ($query) => $query->published(),
                ])
                ->when($category, fn ($query) => $query->whereBelongsTo($category, 'category'))
                ->latest('published_at')
                ->paginate(12),
            'categories' => PostCategory::query()
                ->whereHas('posts', fn ($query) => $query->published())
                ->orderBy('name')
                ->get(),
        ]);
    }
}
