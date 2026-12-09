<x-layouts.blog
    :title="($category ? $category->name.' · ' : '').'Writing — noehassiel'"
    :description="$category?->description ?? 'Notes from building and shipping Laravel apps: what worked, what broke in production, and how we fixed it.'">

    <section class="blog-hero">
        <div class="container">
            <p class="section-label mono">writing{{ $category ? ' / '.$category->slug : '' }}</p>
            <h1 class="section-title">{{ $category?->name ?? 'Notes from the workshop.' }}</h1>
            <p class="section-lead">{{ $category?->description ?? 'What I learn shipping Laravel apps for real clients: the setup, the parts that broke in production, and how we got past them.' }}</p>

            @if ($categories->isNotEmpty())
                <nav class="blog-categories mono" aria-label="Categories">
                    <a href="{{ route('blog.index') }}" @if (! $category) aria-current="page" @endif>all</a>
                    @foreach ($categories as $item)
                        <a href="{{ route('blog.category', $item) }}" @if ($category?->is($item)) aria-current="page" @endif>{{ str($item->name)->lower() }}</a>
                    @endforeach
                </nav>
            @endif
        </div>
    </section>

    <section class="blog-list-section">
        <div class="container">
            @forelse ($posts as $post)
                <article class="blog-card">
                    <p class="blog-meta mono">
                        <time datetime="{{ $post->published_at->toDateString() }}">{{ $post->published_at->format('M j, Y') }}</time>
                        @if ($post->category)
                            <span>{{ str($post->category->name)->lower() }}</span>
                        @endif
                        <span>{{ $post->readingMinutes() }} min read</span>
                    </p>
                    <h2 class="blog-card-title"><a href="{{ route('blog.show', $post) }}">{{ $post->title }}</a></h2>
                    @if ($post->excerpt)
                        <p class="blog-card-excerpt">{{ $post->excerpt }}</p>
                    @endif
                </article>
            @empty
                <p class="blog-empty">Nothing here yet. The first post is on its way.</p>
            @endforelse

            @if ($posts->hasPages())
                <div class="blog-pagination">{{ $posts->links() }}</div>
            @endif
        </div>
    </section>
</x-layouts.blog>
