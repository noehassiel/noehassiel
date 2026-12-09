<?php

namespace Database\Seeders;

use App\Models\Post;
use App\Models\PostCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Imports the Markdown drafts in database/content/blog as unpublished posts.
 *
 * Posts that already exist (matched by slug) are left alone, so edits made in the admin are never overwritten.
 * Run it on production with: php artisan db:seed --class=BlogSeeder --force
 */
class BlogSeeder extends Seeder
{
    public function run(): void
    {
        // Originals first, so a translation can find the post it points at
        $files = collect(File::glob(database_path('content/blog/*.md')))
            ->map(fn (string $path) => $this->parse(File::get($path)))
            ->sortBy(fn (array $file) => isset($file[0]['translation_of']) ? 1 : 0);

        foreach ($files as [$meta, $body]) {

            $category = isset($meta['category'])
                ? PostCategory::firstOrCreate(['slug' => Str::slug($meta['category'])], ['name' => $meta['category']])
                : null;

            Post::firstOrCreate(['slug' => $meta['slug'] ?? Str::slug($meta['title'])], [
                'title' => $meta['title'],
                'excerpt' => $meta['excerpt'] ?? null,
                'body' => $body,
                'post_category_id' => $category?->id,
                'locale' => $meta['locale'] ?? 'en',
                'translation_of_id' => isset($meta['translation_of'])
                    ? Post::query()->where('slug', $meta['translation_of'])->value('id')
                    : null,
                'published_at' => null,
            ]);
        }
    }

    /**
     * Splits simple "key: value" front matter from the Markdown body.
     *
     * @return array{0: array<string, string>, 1: string}
     */
    private function parse(string $contents): array
    {
        if (! preg_match('/\A---\R(.*?)\R---\R(.*)\z/s', $contents, $matches)) {
            return [[], trim($contents)];
        }

        $meta = collect(preg_split('/\R/', $matches[1]))
            ->filter(fn (string $line) => str_contains($line, ':'))
            ->mapWithKeys(function (string $line) {
                [$key, $value] = explode(':', $line, 2);

                return [trim($key) => trim($value)];
            })
            ->all();

        return [$meta, trim($matches[2])];
    }
}
