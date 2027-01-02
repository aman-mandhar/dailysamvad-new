<?php

namespace Tests\Unit;

use App\Filament\RichContent\FacebookPostBlock;
use App\Services\ArticleContentComposer;
use App\Support\FacebookPostUrl;
use App\Support\FacebookShareResolver;
use App\Support\TrustedArticleHtml;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FacebookPostBlockTest extends TestCase
{
    #[DataProvider('supportedUrls')]
    public function test_it_accepts_supported_urls(string $input, string $expected): void
    {
        $this->assertSame($expected, FacebookPostUrl::normalize($input));
    }

    public static function supportedUrls(): array
    {
        return [
            'post' => ['https://www.facebook.com/DailySamvad/posts/123456', 'https://www.facebook.com/DailySamvad/posts/123456'],
            'permalink' => ['https://www.facebook.com/permalink.php?story_fbid=123&id=456', 'https://www.facebook.com/permalink.php?story_fbid=123&id=456'],
            'story' => ['https://www.facebook.com/story.php?id=456&story_fbid=123', 'https://www.facebook.com/story.php?story_fbid=123&id=456'],
            'mobile' => ['https://m.facebook.com/DailySamvad/posts/123456', 'https://www.facebook.com/DailySamvad/posts/123456'],
            'photo' => ['https://www.facebook.com/photo.php?fbid=123456', 'https://www.facebook.com/photo.php?fbid=123456'],
            'video' => ['https://www.facebook.com/DailySamvad/videos/123456', 'https://www.facebook.com/DailySamvad/videos/123456'],
            'watch' => ['https://www.facebook.com/watch/?v=123456789', 'https://www.facebook.com/video.php?v=123456789'],
            'reel' => ['https://www.facebook.com/reel/123456789/', 'https://www.facebook.com/reel/123456789'],
            'share video' => ['https://www.facebook.com/share/v/1F6mqExtot/', 'https://www.facebook.com/share/v/1F6mqExtot/'],
            'share post' => ['https://www.facebook.com/share/p/EXAMPLE/', 'https://www.facebook.com/share/p/EXAMPLE/'],
            'short video' => ['https://fb.watch/EXAMPLE/', 'https://fb.watch/EXAMPLE/'],
            'mobile video' => ['https://m.facebook.com/DailySamvad/videos/123456/', 'https://www.facebook.com/DailySamvad/videos/123456'],
        ];
    }

    #[DataProvider('rejectedUrls')]
    public function test_it_rejects_unsafe_or_unsupported_urls(string $input): void
    {
        $this->assertNull(FacebookPostUrl::normalize($input));
        $this->assertNull(FacebookPostBlock::toHtml(['url' => $input], []));
    }

    public static function rejectedUrls(): array
    {
        return [
            'non facebook' => ['https://example.com/DailySamvad/posts/123'],
            'deceptive host' => ['https://www.facebook.com.evil.test/DailySamvad/posts/123'],
            'javascript' => ['javascript:alert(1)'],
            'http' => ['http://www.facebook.com/DailySamvad/posts/123'],
            'credentials' => ['https://user:pass@www.facebook.com/DailySamvad/posts/123'],
            'html' => ['https://www.facebook.com/DailySamvad/posts/123" onload="alert(1)'],
            'deceptive short host' => ['https://fb.watch.evil.test/abc123/'],
            'internal IP' => ['https://127.0.0.1/share/v/abc123/'],
            'unsupported share path' => ['https://www.facebook.com/share/x/abc123/'],
            'missing story id' => ['https://www.facebook.com/story.php?id=123'],
            'dot path segment' => ['https://www.facebook.com/../posts/123'],
        ];
    }

    public function test_it_renders_a_safe_embed_and_fallback(): void
    {
        $html = FacebookPostBlock::toHtml(['url' => 'https://m.facebook.com/DailySamvad/posts/123456'], []);

        $this->assertStringContainsString('https://www.facebook.com/plugins/post.php?href=', $html);
        $this->assertStringContainsString('title="Facebook post"', $html);
        $this->assertStringContainsString('loading="lazy"', $html);
        $this->assertStringContainsString('height="700"', $html);
        $this->assertStringContainsString('View original post on Facebook', $html);
        $this->assertStringNotContainsString('<script', $html);

        $rendered = (string) (new TrustedArticleHtml)->sanitize($html);
        $this->assertStringContainsString('plugins/post.php?href=', $rendered);
        $this->assertStringContainsString('View original post on Facebook', $rendered);
    }

    public function test_video_uses_the_video_player_and_survives_sanitization(): void
    {
        $html = FacebookPostBlock::toHtml(['url' => 'https://www.facebook.com/PAGE/videos/123456789/'], []);
        $this->assertStringContainsString('plugins/video.php?href=', $html);
        $this->assertStringContainsString('title="Facebook video"', $html);
        $this->assertStringContainsString('allowfullscreen', $html);
        $this->assertStringContainsString('ds-article-embed--facebook-video', $html);
        $this->assertStringContainsString('plugins/video.php?href=', (string) (new TrustedArticleHtml)->sanitize($html));
        $this->assertStringContainsString('aspect-ratio: 16 / 9', file_get_contents(resource_path('css/frontend/article.css')));

        $watch = FacebookPostBlock::toHtml(['url' => 'https://www.facebook.com/watch/?v=123456789'], []);
        $this->assertStringContainsString('plugins/video.php?href=', $watch);
        $this->assertStringContainsString('video.php%3Fv%3D123456789', $watch);
    }

    public function test_unresolved_share_and_reel_keep_a_link_without_an_unverified_player(): void
    {
        foreach (['https://www.facebook.com/share/v/1F6mqExtot/', 'https://www.facebook.com/reel/123456789'] as $url) {
            $html = FacebookPostBlock::toHtml(['url' => $url], []);
            $this->assertStringNotContainsString('<iframe', $html);
            $this->assertStringContainsString('View on Facebook', $html);
            $this->assertStringContainsString('View on Facebook', (string) (new TrustedArticleHtml)->sanitize($html));
        }
    }

    public function test_a_saved_resolved_share_uses_the_video_player_and_preserves_the_original_link(): void
    {
        $html = FacebookPostBlock::toHtml([
            'url' => 'https://www.facebook.com/share/v/1F6mqExtot/',
            'resolved_source' => 'https://www.facebook.com/share/v/1F6mqExtot/',
            'resolved_url' => 'https://www.facebook.com/PAGE/videos/123456789/',
        ], []);

        $this->assertStringContainsString('plugins/video.php?href=', $html);
        $this->assertStringContainsString('href="https://www.facebook.com/share/v/1F6mqExtot/"', $html);

        $stale = FacebookPostBlock::toHtml([
            'url' => 'https://www.facebook.com/share/p/OTHER/',
            'resolved_source' => 'https://www.facebook.com/share/v/1F6mqExtot/',
            'resolved_url' => 'https://www.facebook.com/PAGE/videos/123456789/',
        ], []);
        $this->assertStringNotContainsString('<iframe', $stale);
    }

    public function test_share_resolution_only_follows_valid_public_facebook_redirects(): void
    {
        $source = 'https://www.facebook.com/share/v/1F6mqExtot/';
        $badSource = 'https://www.facebook.com/share/p/EXAMPLE/';
        $target = 'https://www.facebook.com/PAGE/videos/123456789/';
        $resolver = new FacebookShareResolver(fn (string $host): array => ['157.240.1.1']);

        Http::fake([
            $source => Http::response('', 302, ['Location' => $target]),
            $badSource => Http::response('', 302, ['Location' => 'https://127.0.0.1/private']),
        ]);
        $this->assertSame('https://www.facebook.com/PAGE/videos/123456789', $resolver->resolve($source));
        Http::assertSentCount(1);

        $this->assertNull($resolver->resolve($badSource));
        Http::assertSentCount(2);

        $privateResolver = new FacebookShareResolver(fn (string $host): array => ['127.0.0.1']);
        $this->assertNull($privateResolver->resolve($source));
        Http::assertSentCount(2);
    }

    public function test_share_resolution_stops_at_an_unresolved_or_unsafe_destination(): void
    {
        $source = 'https://fb.watch/EXAMPLE/';
        $next = 'https://www.facebook.com/share/v/SECOND/';
        $resolver = new FacebookShareResolver(fn (string $host): array => ['157.240.1.1']);

        Http::fake([
            $source => Http::response('', 302, ['Location' => $next]),
            $next => Http::response('', 200),
        ]);

        $this->assertNull($resolver->resolve($source));
        Http::assertSentCount(2);
    }

    #[DataProvider('heightSettings')]
    public function test_height_is_validated_and_reflected_in_rendered_html(array $config, int $expected): void
    {
        $this->assertSame($expected, FacebookPostBlock::height($config));

        $config['url'] = 'https://www.facebook.com/DailySamvad/posts/123456';
        $this->assertStringContainsString('height="'.$expected.'"', FacebookPostBlock::toHtml($config, []));
        $this->assertStringContainsString('Embed height: '.$expected.'px', FacebookPostBlock::toPreviewHtml($config));
    }

    public static function heightSettings(): array
    {
        return [
            'old block default' => [[], 700],
            'small' => [['height_preset' => 'small'], 400],
            'medium' => [['height_preset' => 'medium'], 550],
            'large' => [['height_preset' => 'large'], 700],
            'extra large' => [['height_preset' => 'extra_large'], 900],
            'custom minimum' => [['height_preset' => 'custom', 'custom_height' => '300'], 300],
            'custom maximum' => [['height_preset' => 'custom', 'custom_height' => 1500], 1500],
            'below range' => [['height_preset' => 'custom', 'custom_height' => '299'], 700],
            'injection' => [['height_preset' => 'custom', 'custom_height' => '700" onload="alert(1)'], 700],
            'malformed preset' => [['height_preset' => ['custom']], 700],
        ];
    }

    public function test_sanitizer_rejects_unauthorized_facebook_iframes(): void
    {
        $sanitizer = new TrustedArticleHtml;

        $this->assertSame('', (string) $sanitizer->sanitize('<iframe src="https://www.facebook.com/evil.php"></iframe>'));
        $this->assertSame('', (string) $sanitizer->sanitize('<iframe src="https://facebook.com.evil.test/plugins/post.php"></iframe>'));
        $this->assertSame('', (string) $sanitizer->sanitize('<iframe src="https://www.facebook.com/plugins/post.php?href=https%3A%2F%2Fevil.test"></iframe>'));
        $this->assertSame('', (string) $sanitizer->sanitize('<iframe src="https://www.facebook.com/plugins/video.php?href=https%3A%2F%2Fwww.facebook.com%2FPAGE%2Fposts%2F123&amp;show_text=false&amp;width=500"></iframe>'));
        $this->assertSame('', (string) $sanitizer->sanitize('<iframe src="https://www.facebook.com/plugins/video.php?href=https%3A%2F%2Fwww.facebook.com%2FPAGE%2Fvideos%2F123%3Fredirect%3Dhttps%3A%2F%2Fevil.test&amp;show_text=false&amp;width=500"></iframe>'));

        $safeSrc = 'https://www.facebook.com/plugins/post.php?href=https%3A%2F%2Fwww.facebook.com%2FDailySamvad%2Fposts%2F123456&amp;show_text=true&amp;width=500';
        $sanitized = (string) $sanitizer->sanitize('<iframe src="'.$safeSrc.'" height="99999" width="99999" onload="alert(1)"></iframe>');
        $this->assertStringContainsString('height="700"', $sanitized);
        $this->assertStringContainsString('width="500"', $sanitized);
        $this->assertStringNotContainsString('onload', $sanitized);
    }

    public function test_multiple_serialized_blocks_render_in_order_with_other_embeds(): void
    {
        $facebook = '<div data-type="customBlock" data-id="facebook-post" data-config='.
            "'{\"url\":\"https://www.facebook.com/DailySamvad/posts/123456\"}'></div>";
        $youtube = '<div data-type="customBlock" data-id="youtube-video" data-config='.
            "'{\"url\":\"https://www.youtube.com/watch?v=dQw4w9WgXcQ\"}'></div>";
        $html = '<p>Before</p>'.$facebook.'<p>Middle</p>'.$facebook.$youtube;
        $rendered = (new ArticleContentComposer(new TrustedArticleHtml))->compose($html)
            ->map(fn ($block) => (string) $block->html)->implode('');

        $this->assertSame(2, substr_count($rendered, 'View original post on Facebook'));
        $this->assertStringContainsString('youtube-nocookie.com/embed/dQw4w9WgXcQ', $rendered);
        $this->assertTrue(strpos($rendered, 'Before') < strpos($rendered, 'Middle'));
    }
}
