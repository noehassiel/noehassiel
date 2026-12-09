<div class="mx-auto max-w-6xl">
    <x-admin.page-header eyebrow="{{ $publishedCount }} publicados" title="Blog" subtitle="Escribe en Markdown; deja la fecha vacía para guardar como borrador">
        <x-slot:actions>
            <x-ui.button variant="outline" :href="route('post-categories.index')" wire:navigate icon="tag">Categorías</x-ui.button>
            <x-ui.button variant="primary" :href="route('posts.create')" wire:navigate icon="plus">Nuevo post</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="admin-rise mb-4" style="--delay: 1">
        <x-ui.input wire:model.live.debounce.300ms="search" placeholder="Buscar por título" left-icon="magnifying-glass" class="sm:max-w-sm" />
    </div>

    <x-admin.widget class="admin-rise" style="--delay: 2" title="Posts" subtitle="noehassiel.com/blog" icon="document-text">
        @forelse ($posts as $post)
            <div wire:key="post-{{ $post->id }}" class="admin-row">
                <a href="{{ route('posts.edit', $post) }}" wire:navigate class="min-w-0 flex-1">
                    <p class="truncate text-sm text-[var(--heading)]">{{ $post->title }}</p>
                    <p class="truncate font-mono text-[11px] text-[var(--muted)]">
                        {{ str($post->locale)->upper() }} · {{ $post->category?->name ?? 'Sin categoría' }} · {{ $post->readingMinutes() }} min
                        @if ($post->published_at)
                            · {{ $post->published_at->translatedFormat('d M Y') }}
                        @endif
                    </p>
                </a>

                @if ($post->isPublished())
                    <x-ui.badge color="green" variant="soft" size="sm" class="shrink-0">Publicado</x-ui.badge>
                @elseif ($post->published_at)
                    <x-ui.badge color="amber" variant="soft" size="sm" class="shrink-0">Programado</x-ui.badge>
                @else
                    <x-ui.badge variant="soft" size="sm" class="shrink-0">Borrador</x-ui.badge>
                @endif

                <a href="{{ route('blog.show', $post) }}" target="_blank" class="shrink-0 text-[var(--muted)] hover:text-[var(--heading)]" aria-label="Ver {{ $post->title }}">
                    <x-ui.icon name="arrow-top-right-on-square" class="size-4" />
                </a>
                <button type="button" wire:click="delete({{ $post->id }})" wire:confirm="¿Borrar «{{ $post->title }}»?" class="shrink-0 text-[var(--muted)] hover:text-red-400" aria-label="Borrar {{ $post->title }}">
                    <x-ui.icon name="trash" class="size-4" />
                </button>
            </div>
        @empty
            <p class="px-4 py-10 text-center text-sm text-[var(--muted)]">
                {{ $search !== '' ? 'Ningún post coincide con la búsqueda.' : 'Aún no hay posts.' }}
            </p>
        @endforelse
    </x-admin.widget>

    @if ($posts->hasPages())
        <div class="mt-4">{{ $posts->links() }}</div>
    @endif
</div>
