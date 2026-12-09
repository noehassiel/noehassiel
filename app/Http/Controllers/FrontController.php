<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Services\GitHubContributions;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class FrontController extends Controller
{
    public function index(GitHubContributions $contributions): View
    {
        return view('welcome', [
            'contributions' => $contributions->recent(),
            'latestPosts' => $this->latestPosts(),
        ]);
    }

    /**
     * The three newest published posts for each language, keyed by post with the languages it shows in.
     * A post without a published translation shows in both languages, like on the blog index.
     *
     * @return Collection<int, array{post: Post, languages: list<string>}>
     */
    private function latestPosts(): Collection
    {
        $posts = Post::query()
            ->published()
            ->with([
                'translationOf' => fn ($query) => $query->published(),
                'translations' => fn ($query) => $query->published(),
            ])
            ->latest('published_at')
            ->limit(12)
            ->get();

        $shown = collect(Post::LOCALES)->mapWithKeys(fn (string $language) => [
            $language => $posts
                ->filter(fn (Post $post) => $post->locale === $language || ! $post->counterpart())
                ->take(3)
                ->pluck('id'),
        ]);

        return $posts
            ->map(fn (Post $post) => [
                'post' => $post,
                'languages' => $shown->filter(fn (Collection $ids) => $ids->contains($post->id))->keys()->all(),
            ])
            ->filter(fn (array $item) => $item['languages'] !== [])
            ->values();
    }
}
