<?php

namespace Tests\Unit;

use App\Filament\RichContent\FacebookPostBlock;
use App\Services\ArticleContentComposer;
use App\Support\FacebookPostUrl;
use App\Support\TrustedArticleHtml;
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
            'unsupported share link' => ['https://www.facebook.com/share/p/abc123/'],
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
