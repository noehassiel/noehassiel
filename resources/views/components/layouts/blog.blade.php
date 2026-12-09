@props([
    'title',
    'description' => __('landing.meta.description', locale: 'en'),
    'canonical' => url()->current(),
    'type' => 'website',
    'lang' => null,
])

<!DOCTYPE html>
<html lang="{{ $lang ?? 'en' }}" data-lang="{{ $lang ?? 'en' }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="theme-color" content="#FAFAF9">
    <link rel="canonical" href="{{ $canonical }}">
    @include('partials.favicons')

    <meta property="og:type" content="{{ $type }}">
    <meta property="og:site_name" content="noehassiel">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:image" content="{{ asset('og-image.png') }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $title }}">
    <meta name="twitter:description" content="{{ $description }}">
    <meta name="twitter:image" content="{{ asset('og-image.png') }}">

    {{-- Same language choice as the landing; a post page always shows its own language --}}
    <script>
        (function () {
            var fixed = @js($lang);
            var language = fixed || 'en';
            try { language = fixed || (localStorage.getItem('os1.language') === 'es' ? 'es' : 'en'); } catch (e) {}
            document.documentElement.dataset.lang = language;
            document.documentElement.lang = language;

            document.addEventListener('click', function (event) {
                var button = event.target.closest('[data-set-language]');
                if (!button) { return; }
                var chosen = button.dataset.setLanguage;
                try { localStorage.setItem('os1.language', chosen); } catch (e) {}
                if (button.tagName === 'BUTTON') {
                    document.documentElement.dataset.lang = chosen;
                    document.documentElement.lang = chosen;
                    document.querySelectorAll('button[data-set-language]').forEach(function (item) {
                        item.setAttribute('aria-pressed', String(item.dataset.setLanguage === chosen));
                    });
                }
            });

            document.addEventListener('DOMContentLoaded', function () {
                document.querySelectorAll('button[data-set-language]').forEach(function (item) {
                    item.setAttribute('aria-pressed', String(item.dataset.setLanguage === language));
                });
            });
        })();
    </script>

    @if (request()->routeIs('blog.show'))
        {{-- The landing's writing cards grow into this page's hero --}}
        <style>@view-transition { navigation: auto; }</style>
    @endif
    @vite(['resources/css/app.css'])
</head>

<body class="landing blog">
    <a href="#main" class="skip-link">Skip to content</a>

    <header class="blog-header">
        <a href="{{ route('home') }}" class="brand" aria-label="noehassiel, home">
            <span class="brand-mark" aria-hidden="true">n<span class="brand-slash">/</span>h<span class="brand-cursor"></span></span>
            <span class="brand-name">noehassiel</span>
        </a>
        <nav class="blog-nav mono" aria-label="Main">
            <a href="{{ route('blog.index') }}" @if (request()->routeIs('blog.*')) aria-current="page" @endif><span data-lang="en">writing</span><span data-lang="es">blog</span></a>
            <a href="{{ route('home') }}#work"><span data-lang="en">work</span><span data-lang="es">proyectos</span></a>
            {{ $switcher ?? '' }}
            <a href="{{ route('home') }}#contact" class="button button-small button-primary"><span data-lang="en">Start a project</span><span data-lang="es">Empezar un proyecto</span></a>
        </nav>
    </header>

    <main id="main">
        {{ $slot }}
    </main>

    <footer class="blog-footer">
        <div class="container blog-footer-inner">
            <p class="blog-footer-ask" data-lang="en">Got a project in mind? <a href="{{ route('home') }}#contact">Let's make something worth it.</a></p>
            <p class="blog-footer-ask" data-lang="es">¿Tienes un proyecto en mente? <a href="{{ route('home') }}#contact">Hagamos algo que valga la pena.</a></p>
            <div class="mono blog-footer-meta">
                <p aria-hidden="true">$ php artisan make:something --with-intention</p>
                <p>© {{ now()->year }} noehassiel · <span data-lang="en">Crafted with intention.</span><span data-lang="es">Hecho con intención.</span></p>
            </div>
        </div>
    </footer>
</body>

</html>
