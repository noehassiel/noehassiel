@props([
    'title',
    'description' => __('landing.meta.description', locale: 'en'),
    'canonical' => url()->current(),
    'type' => 'website',
])

<!DOCTYPE html>
<html lang="en">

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
            <a href="{{ route('blog.index') }}" @if (request()->routeIs('blog.*')) aria-current="page" @endif>writing</a>
            <a href="{{ route('home') }}#work">work</a>
            <a href="{{ route('home') }}#contact" class="button button-small button-primary">Start a project</a>
        </nav>
    </header>

    <main id="main">
        {{ $slot }}
    </main>

    <footer class="blog-footer">
        <div class="container blog-footer-inner">
            <p class="blog-footer-ask">Got a project in mind? <a href="{{ route('home') }}#contact">Let's make something worth it.</a></p>
            <div class="mono blog-footer-meta">
                <p aria-hidden="true">$ php artisan make:something --with-intention</p>
                <p>© {{ now()->year }} noehassiel · Crafted with intention.</p>
            </div>
        </div>
    </footer>
</body>

</html>
