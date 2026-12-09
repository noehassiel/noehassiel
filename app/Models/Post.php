<?php

namespace App\Models;

use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    public const LOCALES = ['en', 'es'];

    /**
     * Mirrors the column default so a freshly created post already has a locale.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'locale' => 'en',
    ];

    protected $fillable = [
        'post_category_id',
        'locale',
        'translation_of_id',
        'title',
        'slug',
        'excerpt',
        'body',
        'image_path',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PostCategory::class, 'post_category_id');
    }

    public function translationOf(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'translation_of_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(Post::class, 'translation_of_id');
    }

    /**
     * The same post in the other language, whichever side of the link this one is on.
     */
    public function counterpart(): ?Post
    {
        return $this->translationOf ?? $this->translations->first();
    }

    /**
     * Posts the public can read: a publish date that has already arrived.
     */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->published_at->isPast();
    }

    /**
     * The body is Markdown written only by the admin, so inline HTML (such as rel="sponsored" links) is kept.
     */
    public function html(): string
    {
        return Str::markdown($this->body, ['html_input' => 'allow', 'allow_unsafe_links' => false]);
    }

    /**
     * The post's image, served through the site so the disk can stay private.
     * The version parameter changes with the file, so browsers can cache it for good.
     */
    public function imageUrl(): ?string
    {
        $path = $this->imagePath();

        if ($path === null) {
            return null;
        }

        return route('blog.image', ['post' => $this, 'v' => substr(md5($path), 0, 8)]);
    }

    /**
     * A translation without its own image shares the original's, so one upload covers both languages.
     */
    public function imagePath(): ?string
    {
        return $this->image_path ?? $this->translationOf?->image_path;
    }

    public function readingMinutes(): int
    {
        return max(1, (int) ceil(str_word_count(strip_tags($this->body)) / 230));
    }
}
