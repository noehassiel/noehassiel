<x-layouts.blog
    :title="$post->title.' — noehassiel'"
    :description="$post->excerpt ?? str($post->body)->stripTags()->limit(155)"
    :canonical="route('blog.show', $post)"
    type="article">

    <article class="blog-post">
        <header class="blog-post-header container">
            <p class="blog-meta mono">
                @if ($post->published_at)
                    <time datetime="{{ $post->published_at->toDateString() }}">{{ $post->published_at->format('M j, Y') }}</time>
                @endif
                @if ($post->category)
                    <a href="{{ route('blog.category', $post->category) }}">{{ str($post->category->name)->lower() }}</a>
                @endif
                <span>{{ $post->readingMinutes() }} min read</span>
                @unless ($post->isPublished())
                    <span class="blog-draft">{{ $post->published_at ? 'scheduled' : 'draft' }}</span>
                @endunless
            </p>
            <h1 class="blog-post-title">{{ $post->title }}</h1>
            @if ($post->excerpt)
                <p class="section-lead">{{ $post->excerpt }}</p>
            @endif
            <p class="blog-byline mono">by noehassiel · artisan developer, Puebla</p>
        </header>

        <div class="blog-prose container">
            {!! $post->html() !!}
        </div>
    </article>

    @if ($related->isNotEmpty())
        <section class="blog-related">
            <div class="container">
                <p class="section-label mono">keep reading</p>
                @foreach ($related as $item)
                    <article class="blog-card">
                        <p class="blog-meta mono"><time datetime="{{ $item->published_at->toDateString() }}">{{ $item->published_at->format('M j, Y') }}</time></p>
                        <h2 class="blog-card-title"><a href="{{ route('blog.show', $item) }}">{{ $item->title }}</a></h2>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.blog>
