<?php

namespace App\Livewire\Blog;

use App\Models\PostCategory;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

class Categories extends Component
{
    public ?int $editingId = null;

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    public function edit(PostCategory $category): void
    {
        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->slug = $category->slug;
        $this->description = (string) $category->description;
    }

    public function cancel(): void
    {
        $this->reset(['editingId', 'name', 'slug', 'description']);
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->slug = Str::slug($this->slug ?: $this->name);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:100', Rule::unique('post_categories', 'slug')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        PostCategory::updateOrCreate(['id' => $this->editingId], [
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'description' => $validated['description'] ?: null,
        ]);

        $this->cancel();
    }

    /**
     * Posts in a deleted category stay published, just without a category.
     */
    public function delete(PostCategory $category): void
    {
        $category->delete();

        if ($this->editingId === $category->id) {
            $this->cancel();
        }
    }

    public function render(): View
    {
        return view('livewire.blog.categories', [
            'categories' => PostCategory::query()->withCount('posts')->orderBy('name')->get(),
        ])->layout('components.layouts.app.main', ['title' => 'Categorías']);
    }
}
