<div class="mx-auto max-w-4xl">
    <x-admin.page-header :back="route('posts.index')" back-label="Blog" :title="$post?->title ?? 'Nuevo post'">
        <x-slot:actions>
            @if ($post)
                <x-ui.button variant="ghost" :href="route('blog.show', $post)" target="_blank" icon="arrow-top-right-on-square">Ver</x-ui.button>
            @endif
            @unless ($post?->isPublished())
                <x-ui.button variant="outline" wire:click="publishNow">Publicar ahora</x-ui.button>
            @endunless
            <x-ui.button variant="primary" wire:click="save">Guardar</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <form wire:submit="save" class="space-y-6">
        <x-ui.field>
            <x-ui.label>Título</x-ui.label>
            <x-ui.input wire:model.live.debounce.400ms="title" required />
            <x-ui.error name="title" />
        </x-ui.field>

        <div class="grid gap-6 sm:grid-cols-2">
            <x-ui.field>
                <x-ui.label>Slug</x-ui.label>
                <x-ui.input wire:model="slug" />
                <x-ui.error name="slug" />
            </x-ui.field>

            <x-ui.field>
                <x-ui.label>Categoría</x-ui.label>
                <x-ui.select wire:model="categoryId" placeholder="Sin categoría" clearable>
                    @foreach ($categories as $category)
                        <x-ui.select.option value="{{ $category->id }}">{{ $category->name }}</x-ui.select.option>
                    @endforeach
                </x-ui.select>
                <x-ui.error name="categoryId" />
            </x-ui.field>
        </div>

        <div class="grid gap-6 sm:grid-cols-2">
            <x-ui.field>
                <x-ui.label>Idioma</x-ui.label>
                <x-ui.select wire:model.live="locale">
                    <x-ui.select.option value="en">English</x-ui.select.option>
                    <x-ui.select.option value="es">Español</x-ui.select.option>
                </x-ui.select>
                <x-ui.error name="locale" />
            </x-ui.field>

            <x-ui.field>
                <x-ui.label>Traducción de</x-ui.label>
                <x-ui.select wire:model="translationOfId" placeholder="Es un post original" clearable>
                    @foreach ($originals as $original)
                        <x-ui.select.option value="{{ $original->id }}">{{ $original->title }}</x-ui.select.option>
                    @endforeach
                </x-ui.select>
                <x-ui.error name="translationOfId" />
            </x-ui.field>
        </div>

        <x-ui.field>
            <x-ui.label>Imagen (hero y tarjeta de la landing)</x-ui.label>
            @php
                $preview = $image && str_starts_with((string) $image->getMimeType(), 'image/') ? $image->temporaryUrl() : $post?->imageUrl();
            @endphp
            @if ($preview)
                <div class="relative mb-3 aspect-[4/3] w-full max-w-sm overflow-hidden rounded-lg border border-black/10 bg-neutral-100 dark:border-white/10 dark:bg-neutral-900">
                    <img src="{{ $preview }}" alt="" class="size-full object-cover" />
                </div>
            @endif
            <div class="flex flex-wrap items-center gap-3">
                <input type="file" wire:model="image" accept="image/jpeg,image/png,image/webp"
                    class="text-sm text-neutral-600 file:mr-3 file:rounded-md file:border-0 file:bg-neutral-900 file:px-3 file:py-1.5 file:text-sm file:text-white dark:text-neutral-300 dark:file:bg-white dark:file:text-neutral-900" />
                @if ($post?->image_path || $image)
                    <x-ui.button variant="ghost" size="sm" wire:click="removeImage" wire:confirm="¿Quitar la imagen?">Quitar</x-ui.button>
                @endif
            </div>
            <p class="mt-1 hidden text-xs text-neutral-500" wire:loading.class.remove="hidden" wire:target="image">Subiendo…</p>
            <p class="mt-1 text-xs text-neutral-500">JPG, PNG o WebP, hasta 5 MB. Vertical (4:5) se ve mejor en la landing.</p>
            <x-ui.error name="image" />
        </x-ui.field>

        <x-ui.field>
            <x-ui.label>Resumen</x-ui.label>
            <x-ui.textarea wire:model="excerpt" rows="2" />
            <x-ui.error name="excerpt" />
        </x-ui.field>

        <x-ui.field>
            <x-ui.label>Contenido (Markdown)</x-ui.label>
            <x-ui.textarea wire:model="body" rows="24" class="font-mono text-[13px]" />
            <x-ui.error name="body" />
        </x-ui.field>

        <x-ui.field>
            <x-ui.label>Fecha de publicación (hora de Puebla)</x-ui.label>
            <x-ui.input type="datetime-local" wire:model="publishedAt" class="sm:max-w-xs" />
            <x-ui.error name="publishedAt" />
        </x-ui.field>

        <div class="flex items-center gap-4">
            <x-ui.button variant="primary" type="submit">Guardar</x-ui.button>
            <x-action-message on="post-saved">Guardado.</x-action-message>
        </div>
    </form>
</div>
