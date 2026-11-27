@extends('layouts.frontend')

@section('content')
    <div class="ds-container py-4 sm:py-5">
        <div class="ds-home-top ds-main-grid mt-6" data-sticky-columns>
            <div class="min-w-0 space-y-8" data-sticky-column>
                @if ($heroPosts->isNotEmpty())
                    <x-news.lead-slider :posts="$heroPosts" />
                    <x-frontend.whatsapp-join />
                    <x-frontend.push-notification-opt-in />
                @elseif (app()->environment(['local', 'development']))
                    <div class="ds-home-top__empty">Published top stories will appear here.</div>
                @endif
                @if ($homepageInlineAdvertisements->isNotEmpty())
                    <div class="ds-home-between-section-ads">
                        @foreach ($homepageInlineAdvertisements as $advertisement)
                            <x-advertisement.slot :advertisement="$advertisement" />
                        @endforeach
                    </div>
                @endif
                <section aria-labelledby="video-news-heading">
                    <div class="ds-section-heading">
                        <h2 id="video-news-heading" class="ds-section-heading__title">Video News</h2>
                        <span class="ds-section-heading__line" aria-hidden="true"></span>
                    </div>
                    <div class="space-y-4">
                        <x-youtube-playlist-player placement="homepage" />
                        <x-youtube-playlist-player placement="homepage" layout="grid" :limit="14" />
                    </div>
                </section>
                <x-advertisement.slot :advertisement="$homepageAfterYoutubeAdvertisement" />
                @if ($categorySections->isNotEmpty())
                    <section class="ds-home-sections-shell" data-home-category-sections aria-labelledby="more-stories-heading">
                        <header class="ds-home-sections-shell__header">
                            <div>
                                <p class="ds-home-sections-shell__eyebrow">Explore Daily Samvad</p>
                                <h2 id="more-stories-heading">More Stories</h2>
                            </div>
                            <p>Latest reporting, organised by topic.</p>
                        </header>

                        <div class="ds-home-sections">
                            @foreach ($categorySections as $section)
                                <x-news.category-section :section="$section" />
                            @endforeach
                        </div>
                    </section>
                @endif
            </div>

            <x-news.sidebar.index :widgets="$sidebarWidgets" :sticky="$sidebarSticky" context="homepage" />
        </div>
    </div>
@endsection
