<!DOCTYPE html>
<html lang="@yield('language', str_replace('_', '-', app()->getLocale()))" class="scheme-light dark:scheme-dark">
    <head>
        @if(config('services.mgid.site_id'))
        <script async src="https://jsc.mgid.com/site/{{ config('services.mgid.site_id') }}.js"></script>
        @endif

        @if(config('services.google_analytics.measurement_id'))
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ config('services.google_analytics.measurement_id') }}"></script>

        <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}

        gtag('js', new Date());

        gtag('config', '{{ config('services.google_analytics.measurement_id') }}');
        </script>
        @endif

        @if(config('services.comscore.client_id'))
        <script>
        var _comscore = _comscore || [];
        _comscore.push({
          c1: "2",
          c2: "{{ config('services.comscore.client_id') }}",
          options: { enableFirstPartyCookie: "false" }
        });
        (function() {
          var s = document.createElement("script");
          var el = document.getElementsByTagName("script")[0];
          s.async = true;
          s.src = "https://sb.scorecardresearch.com/cs/{{ config('services.comscore.client_id') }}/beacon.js";
          el.parentNode.insertBefore(s, el);
        })();
        </script>
        @endif

        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <x-seo.meta :data="app(\App\SEO\SEOManager::class)->forCurrentPage([
            'article' => $article ?? null,
            'archive' => $archive ?? null,
            'page' => $page ?? null,
            'heroPost' => $heroPost ?? (isset($heroPosts) ? $heroPosts->first() : null),
            'title' => trim($__env->yieldContent('title')),
            'description' => trim($__env->yieldContent('meta_description')),
            'robots' => trim($__env->yieldContent('robots')),
            'canonical' => trim($__env->yieldContent('canonical')) ?: null,
        ])" />

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Anek+Devanagari:wght@400;500;600;700;800&display=swap" rel="stylesheet">

        @stack('head')
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="ds-site">
        <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-amber-500 focus:px-4 focus:py-2 focus:font-semibold focus:text-slate-950">
            Skip to content
        </a>

        <x-frontend.header :main-menu="$mainMenu" :breaking-news="$globalBreakingNews" />
        <x-frontend.advertisements.3in1 />

        <div class="ds-container pt-4">
            @foreach (['success', 'error', 'warning', 'info'] as $flashType)
                @if (session()->has($flashType))
                    <x-frontend.alert :type="$flashType" :message="session($flashType)" />
                @endif
            @endforeach
        </div>

        <main id="main-content" tabindex="-1">
            @yield('content')

            <section class="ds-container py-6" aria-labelledby="layout-youtube-heading">
                <h2 id="layout-youtube-heading" class="mb-4 text-xl font-bold">Watch on Daily Samvad</h2>
                <iframe
                    class="aspect-video w-full rounded-lg border-0"
                    src="https://www.youtube-nocookie.com/embed/Rs9dqPKKsh0"
                    title="Daily Samvad YouTube video"
                    width="1280"
                    height="720"
                    style="height: auto"
                    loading="lazy"
                    referrerpolicy="strict-origin-when-cross-origin"
                    allow="accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; web-share"
                    allowfullscreen
                ></iframe>
            </section>
        </main>

        <x-frontend.footer />
        <script type="application/json" id="firebase-web-config">{!! json_encode([
            'apiKey' => config('firebase.web.api_key'),
            'authDomain' => config('firebase.web.auth_domain'),
            'projectId' => config('firebase.web.project_id'),
            'storageBucket' => config('firebase.web.storage_bucket'),
            'messagingSenderId' => config('firebase.web.messaging_sender_id'),
            'appId' => config('firebase.web.app_id'),
            'measurementId' => config('firebase.web.measurement_id'),
            'vapidKey' => config('firebase.web.vapid_key'),
            'authenticated' => auth()->check(),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
        @stack('scripts')
    </body>
</html>
