<div class="mx-auto max-w-4xl">
    <x-admin.page-header :back="route('posts.index')" back-label="Blog" title="Categorías" />

    <form wire:submit="save" class="admin-rise mb-6 grid gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
        <x-ui.field>
            <x-ui.label>Nombre</x-ui.label>
            <x-ui.input wire:model="name" required />
            <x-ui.error name="name" />
        </x-ui.field>
        <x-ui.field>
            <x-ui.label>Slug</x-ui.label>
            <x-ui.input wire:model="slug" placeholder="Se genera del nombre" />
            <x-ui.error name="slug" />
        </x-ui.field>
        <div class="flex gap-2">
            @if ($editingId)
                <x-ui.button variant="ghost" wire:click="cancel">Cancelar</x-ui.button>
            @endif
            <x-ui.button variant="primary" type="submit">{{ $editingId ? 'Guardar' : 'Agregar' }}</x-ui.button>
        </div>
        <x-ui.field class="sm:col-span-3">
            <x-ui.label>Descripción</x-ui.label>
            <x-ui.input wire:model="description" />
            <x-ui.error name="description" />
        </x-ui.field>
    </form>

    <x-admin.widget class="admin-rise" style="--delay: 1" title="Categorías" icon="tag">
        @forelse ($categories as $category)
            <div wire:key="category-{{ $category->id }}" class="admin-row">
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm text-[var(--heading)]">{{ $category->name }}</p>
                    <p class="truncate font-mono text-[11px] text-[var(--muted)]">/blog/category/{{ $category->slug }} · {{ $category->posts_count }} posts</p>
                </div>
                <button type="button" wire:click="edit({{ $category->id }})" class="shrink-0 text-[var(--muted)] hover:text-[var(--heading)]" aria-label="Editar {{ $category->name }}">
                    <x-ui.icon name="pencil-square" class="size-4" />
                </button>
                <button type="button" wire:click="delete({{ $category->id }})" wire:confirm="¿Borrar «{{ $category->name }}»? Sus posts quedan sin categoría." class="shrink-0 text-[var(--muted)] hover:text-red-400" aria-label="Borrar {{ $category->name }}">
                    <x-ui.icon name="trash" class="size-4" />
                </button>
            </div>
        @empty
            <p class="px-4 py-10 text-center text-sm text-[var(--muted)]">Aún no hay categorías.</p>
        @endforelse
    </x-admin.widget>
</div>
