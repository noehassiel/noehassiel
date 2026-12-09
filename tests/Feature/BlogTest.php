<?php

use App\Livewire\Blog\Categories;
use App\Livewire\Blog\Edit;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\User;
use Database\Seeders\BlogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

test('a new image replaces the old one, and the translation shows it without its own upload', function () {
    Storage::fake('public');
    config(['filesystems.blog_disk' => 'public']);
    $this->actingAs(User::factory()->admin()->create());
    $post = Post::factory()->create(['image_path' => UploadedFile::fake()->image('old.jpg')->store('blog', 'public')]);
    $oldPath = $post->image_path;
    $translation = Post::factory()->create(['locale' => 'es', 'translation_of_id' => $post->id]);

    Livewire::test(Edit::class, ['post' => $post])
        ->set('image', UploadedFile::fake()->image('hero.jpg', 1200, 1500))
        ->call('save')
        ->assertHasNoErrors();

    $newPath = $post->fresh()->image_path;
    Storage::disk('public')->assertMissing($oldPath);
    Storage::disk('public')->assertExists($newPath);
    expect($newPath)->not->toBe($oldPath);

    auth()->logout();
    $this->get($translation->fresh()->imageUrl())
        ->assertOk()
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
});

test('a draft image stays private like the draft itself', function () {
    Storage::fake('public');
    config(['filesystems.blog_disk' => 'public']);
    $post = Post::factory()->draft()->create(['image_path' => UploadedFile::fake()->image('hero.jpg')->store('blog', 'public')]);

    $this->get(route('blog.image', $post))->assertNotFound();
    $this->actingAs(User::factory()->admin()->create())->get(route('blog.image', $post))->assertOk();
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
        ->and(Post::count())->toBe(6);

    $spanish = Post::firstWhere('slug', 'averiguar-por-que-fallo-un-deploy-preguntandole-a-tu-agente');
    expect($spanish->locale)->toBe('es')
        ->and($spanish->translation_of_id)->toBe($post->id);
});

test('a post links to its published translation and back', function () {
    $english = Post::factory()->create(['title' => 'English post']);
    $spanish = Post::factory()->create(['title' => 'Post en español', 'locale' => 'es', 'translation_of_id' => $english->id]);

    $this->get(route('blog.show', $english))
        ->assertSee(route('blog.show', $spanish))
        ->assertSee('Leer en español');

    $this->get(route('blog.show', $spanish))
        ->assertSee('lang="es"', false)
        ->assertSee(route('blog.show', $english))
        ->assertSee('Read in English');
});

test('an unpublished translation is not linked for the public', function () {
    $english = Post::factory()->create();
    $draft = Post::factory()->draft()->create(['locale' => 'es', 'translation_of_id' => $english->id]);

    $this->get(route('blog.show', $english))->assertDontSee(route('blog.show', $draft));
});

test('the index tags a post by language only when its other version is published', function () {
    $paired = Post::factory()->create(['slug' => 'paired']);
    Post::factory()->create(['slug' => 'paired-es', 'locale' => 'es', 'translation_of_id' => $paired->id]);
    $alone = Post::factory()->create(['slug' => 'alone']);
    Post::factory()->draft()->create(['locale' => 'es', 'translation_of_id' => $alone->id]);

    $html = $this->get(route('blog.index'))->getContent();

    expect(preg_match('/<article class="blog-card"\s+data-lang="en"[^>]*>(?:(?!<\/article>).)*\/blog\/paired"/s', $html))->toBe(1)
        ->and(preg_match('/<article class="blog-card"\s+data-lang="es"[^>]*>(?:(?!<\/article>).)*\/blog\/paired-es"/s', $html))->toBe(1)
        ->and(preg_match('/<article class="blog-card"\s+lang="en"[^>]*>(?:(?!<\/article>).)*\/blog\/alone"/s', $html))->toBe(1);
});

test('a translation must point at a post in the other language', function () {
    $this->actingAs(User::factory()->admin()->create());
    $english = Post::factory()->create();

    Livewire::test(Edit::class)
        ->set('title', 'Another English post')
        ->set('body', 'Body')
        ->set('locale', 'en')
        ->set('translationOfId', (string) $english->id)
        ->call('save')
        ->assertHasErrors('translationOfId')
        ->set('locale', 'es')
        ->call('save')
        ->assertHasNoErrors();

    expect(Post::firstWhere('slug', 'another-english-post')->translation_of_id)->toBe($english->id);
});
