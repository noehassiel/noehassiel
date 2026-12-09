<?php

use App\Livewire\Blog\Categories;
use App\Livewire\Blog\Edit;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\User;
use Database\Seeders\BlogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('the blog lists only posts whose publish date has arrived', function () {
    Post::factory()->create(['title' => 'Live post']);
    Post::factory()->draft()->create(['title' => 'Draft post']);
    Post::factory()->scheduled()->create(['title' => 'Scheduled post']);

    $this->get(route('blog.index'))
        ->assertOk()
        ->assertSee('Live post')
        ->assertDontSee('Draft post')
        ->assertDontSee('Scheduled post');
});

test('a category page shows only its own posts', function () {
    $cloud = PostCategory::factory()->create(['slug' => 'laravel-cloud']);
    Post::factory()->for($cloud, 'category')->create(['title' => 'Queues on Cloud']);
    Post::factory()->create(['title' => 'Something else']);

    $this->get(route('blog.category', $cloud))
        ->assertOk()
        ->assertSee('Queues on Cloud')
        ->assertDontSee('Something else');
});

test('a post renders its markdown and keeps sponsored links', function () {
    $post = Post::factory()->create([
        'body' => "## Heading\n\nTry <a href=\"https://cloud.laravel.com\" rel=\"sponsored\">Laravel Cloud</a>.",
    ]);

    $this->get(route('blog.show', $post))
        ->assertOk()
        ->assertSee('<h2>Heading</h2>', false)
        ->assertSee('rel="sponsored"', false);
});

test('drafts are hidden from the public but the admin can preview them', function () {
    $draft = Post::factory()->draft()->create();

    $this->get(route('blog.show', $draft))->assertNotFound();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('blog.show', $draft))
        ->assertOk()
        ->assertSee('draft');
});

test('only the admin can manage posts', function () {
    $this->get(route('posts.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->forClient()->create())
        ->get(route('posts.index'))
        ->assertForbidden();
});

test('the admin writes a post and publishes it in Puebla time', function () {
    $this->actingAs(User::factory()->admin()->create());
    $category = PostCategory::factory()->create();

    Livewire::test(Edit::class)
        ->set('title', 'Moving off shared hosting')
        ->set('body', 'Body text')
        ->set('categoryId', (string) $category->id)
        ->set('publishedAt', '2026-12-10T09:00')
        ->call('save')
        ->assertHasNoErrors();

    $post = Post::firstWhere('slug', 'moving-off-shared-hosting');

    expect($post->post_category_id)->toBe($category->id)
        ->and($post->published_at->copy()->utc()->toDateTimeString())->toBe('2026-12-10 15:00:00');
});

test('the slug stays put once a post is saved', function () {
    $this->actingAs(User::factory()->admin()->create());
    $post = Post::factory()->create(['slug' => 'original-slug']);

    Livewire::test(Edit::class, ['post' => $post])
        ->set('title', 'A brand new title')
        ->call('save')
        ->assertHasNoErrors();

    expect($post->fresh()->slug)->toBe('original-slug');
});

test('deleting a category keeps its posts', function () {
    $this->actingAs(User::factory()->admin()->create());
    $post = Post::factory()->create();

    Livewire::test(Categories::class)->call('delete', $post->category->id);

    expect($post->fresh())->not->toBeNull()
        ->and($post->fresh()->post_category_id)->toBeNull();
});

test('the seeder imports the drafts once and never overwrites edits', function () {
    $this->seed(BlogSeeder::class);

    $post = Post::firstWhere('slug', 'finding-out-why-a-deploy-failed-by-asking-your-coding-agent');
    expect($post)->not->toBeNull()
        ->and($post->published_at)->toBeNull()
        ->and($post->category->name)->toBe('Laravel Cloud')
        ->and($post->body)->not->toStartWith('---');

    $post->update(['body' => 'Edited in the admin']);
    $this->seed(BlogSeeder::class);

    expect($post->fresh()->body)->toBe('Edited in the admin')
        ->and(Post::count())->toBe(3);
});
