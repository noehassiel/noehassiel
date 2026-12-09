<x-layouts.blog
    :title="($category ? $category->name.' · ' : '').'Writing — noehassiel'"
    :description="$category?->description ?? 'Notes from building and shipping Laravel apps: what worked, what broke in production, and how we fixed it.'">

    <x-slot:switcher>
        <span class="blog-language" role="group" aria-label="Language / Idioma">
            <button type="button" data-set-language="en" aria-pressed="true">EN</button>
            <button type="button" data-set-language="es" aria-pressed="false">ES</button>
        </span>
    </x-slot:switcher>

    <section class="blog-hero">
        <div class="container">
            <p class="section-label mono"><span data-lang="en">writing</span><span data-lang="es">blog</span>{{ $category ? ' / '.$category->slug : '' }}</p>
            @if ($category)
                <h1 class="section-title">{{ $category->name }}</h1>
                @if ($category->description)
                    <p class="section-lead">{{ $category->description }}</p>
                @endif
            @else
                <h1 class="section-title"><span data-lang="en">Notes from the workshop.</span><span data-lang="es">Notas desde el taller.</span></h1>
                <p class="section-lead">
                    <span data-lang="en">What I learn shipping Laravel apps for real clients: the setup, the parts that broke in production, and how we got past them.</span>
                    <span data-lang="es">Lo que aprendo lanzando apps de Laravel para clientes reales: cómo las configuro, lo que se rompió en producción y cómo lo resolvimos.</span>
                </p>
            @endif

            @if ($categories->isNotEmpty())
                <nav class="blog-categories mono" aria-label="Categories">
                    <a href="{{ route('blog.index') }}" @if (! $category) aria-current="page" @endif><span data-lang="en">all</span><span data-lang="es">todo</span></a>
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
                {{-- A post with a published version in the other language only shows in its own; a post without one always shows --}}
                <article class="blog-card" @if ($post->counterpart()) data-lang="{{ $post->locale }}" @endif lang="{{ $post->locale }}">
                    <p class="blog-meta mono">
                        <time datetime="{{ $post->published_at->toDateString() }}">{{ $post->published_at->locale($post->locale)->translatedFormat($post->locale === 'es' ? 'j M Y' : 'M j, Y') }}</time>
                        @if ($post->category)
                            <span>{{ str($post->category->name)->lower() }}</span>
                        @endif
                        <span>{{ $post->readingMinutes() }} min {{ $post->locale === 'es' ? 'de lectura' : 'read' }}</span>
                    </p>
                    <h2 class="blog-card-title"><a href="{{ route('blog.show', $post) }}">{{ $post->title }}</a></h2>
                    @if ($post->excerpt)
                        <p class="blog-card-excerpt">{{ $post->excerpt }}</p>
                    @endif
                </article>
            @empty
                <p class="blog-empty"><span data-lang="en">Nothing here yet. The first post is on its way.</span><span data-lang="es">Todavía no hay nada. El primer post viene en camino.</span></p>
            @endforelse

            @if ($posts->hasPages())
                <div class="blog-pagination">{{ $posts->links() }}</div>
            @endif
        </div>
    </section>
</x-layouts.blog>
