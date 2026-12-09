<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\PostCategory;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    /**
     * Streams a post's image from the blog disk. Same visibility as the post itself.
     */
    public function image(Post $post): StreamedResponse
    {
        $path = $post->imagePath();

        abort_unless($path && ($post->isPublished() || Gate::allows('access-admin')), 404);

        $disk = Storage::disk(config('filesystems.blog_disk'));

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, headers: [
            'Cache-Control' => $post->isPublished() ? 'public, max-age=31536000, immutable' : 'private, no-store',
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
