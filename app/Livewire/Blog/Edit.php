<?php

namespace App\Livewire\Blog;

use App\Models\Post;
use App\Models\PostCategory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Edit extends Component
{
    use WithFileUploads;

    public ?Post $post = null;

    public string $title = '';

    public string $slug = '';

    public string $excerpt = '';

    public string $body = '';

    public ?string $categoryId = null;

    public string $locale = 'en';

    /** The post this one translates, in the other language */
    public ?string $translationOfId = null;

    /** A new image for the hero and the landing card; replaces the current one on save */
    public ?TemporaryUploadedFile $image = null;

    /** Local datetime in the app timezone (Puebla); empty keeps the post as a draft */
    public string $publishedAt = '';

    public function mount(?Post $post = null): void
    {
        if ($post?->exists) {
            $this->post = $post;
            $this->title = $post->title;
            $this->slug = $post->slug;
            $this->excerpt = (string) $post->excerpt;
            $this->body = $post->body;
            $this->categoryId = $post->post_category_id ? (string) $post->post_category_id : null;
            $this->locale = $post->locale;
            $this->translationOfId = $post->translation_of_id ? (string) $post->translation_of_id : null;
            $this->publishedAt = $post->published_at?->format('Y-m-d\TH:i') ?? '';
        }
    }

    /**
     * Keep the slug following the title until the post has been saved once, so published links never move.
     */
    public function updatedTitle(): void
    {
        if ($this->post === null) {
            $this->slug = Str::slug($this->title);
        }
    }

    public function publishNow(): void
    {
        $this->publishedAt = now()->format('Y-m-d\TH:i');
        $this->save();
    }

    public function save(): void
    {
        $this->slug = Str::slug($this->slug ?: $this->title);

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', Rule::unique('posts', 'slug')->ignore($this->post?->id)],
            'excerpt' => ['nullable', 'string', 'max:300'],
            'body' => ['required', 'string'],
            'categoryId' => ['nullable', Rule::exists('post_categories', 'id')],
            'locale' => ['required', Rule::in(Post::LOCALES)],
            'translationOfId' => ['nullable', Rule::exists('posts', 'id')->whereNot('locale', $this->locale)],
            'publishedAt' => ['nullable', 'date'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $attributes = [
            'title' => $validated['title'],
            'slug' => $validated['slug'],
            'excerpt' => $validated['excerpt'] ?: null,
            'body' => $validated['body'],
            'post_category_id' => $validated['categoryId'] ?: null,
            'locale' => $validated['locale'],
            'translation_of_id' => $validated['translationOfId'] ?: null,
            'published_at' => $validated['publishedAt'] ? Carbon::parse($validated['publishedAt']) : null,
        ];

        if ($this->image) {
            $previous = $this->post?->image_path;
            $attributes['image_path'] = $this->image->store('blog', config('filesystems.blog_disk'));
            $this->image = null;

            if ($previous) {
                Storage::disk(config('filesystems.blog_disk'))->delete($previous);
            }
        }

        if ($this->post) {
            $this->post->update($attributes);
            $this->dispatch('post-saved');

            return;
        }

        $post = Post::create($attributes);

        $this->redirectRoute('posts.edit', $post, navigate: true);
    }

    public function removeImage(): void
    {
        $this->image = null;

        if ($this->post?->image_path) {
            Storage::disk(config('filesystems.blog_disk'))->delete($this->post->image_path);
            $this->post->update(['image_path' => null]);
        }
    }

    public function render(): View
    {
        return view('livewire.blog.edit', [
            'categories' => PostCategory::query()->orderBy('name')->get(),
            'originals' => Post::query()
                ->where('locale', '!=', $this->locale)
                ->whereNull('translation_of_id')
                ->when($this->post, fn ($query) => $query->whereKeyNot($this->post->id))
                ->orderBy('title')
                ->get(['id', 'title']),
        ])->layout('components.layouts.app.main', ['title' => $this->post?->title ?? 'Nuevo post']);
    }
}
