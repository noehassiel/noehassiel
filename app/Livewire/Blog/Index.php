<?php

namespace App\Livewire\Blog;

use App\Models\Post;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function delete(Post $post): void
    {
        $post->delete();
    }

    public function render(): View
    {
        $posts = Post::query()
            ->with('category')
            ->when($this->search !== '', fn (Builder $query) => $query->where('title', 'like', "%{$this->search}%"))
            ->orderByRaw('published_at is null desc')
            ->latest('published_at')
            ->latest()
            ->paginate(20);

        return view('livewire.blog.index', [
            'posts' => $posts,
            'publishedCount' => Post::query()->published()->count(),
        ])->layout('components.layouts.app.main', ['title' => 'Blog']);
    }
}
