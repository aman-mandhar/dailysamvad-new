<?php

namespace App\Filament\RichContent;

use App\Support\FacebookPostUrl;
use App\Support\FacebookShareResolver;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class FacebookPostBlock extends RichContentCustomBlock
{
    private const HEIGHTS = [
        'small' => 400,
        'medium' => 550,
        'large' => 700,
        'extra_large' => 900,
    ];

    public static function getId(): string
    {
        return 'facebook-post';
    }

    public static function getLabel(): string
    {
        return 'ⓕ Facebook Post / Video';
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action->schema([
            TextInput::make('url')
                ->label('Facebook Post / Video URL')
                ->placeholder('https://www.facebook.com/page/posts/123456789')
                ->helperText(fn (Get $get): string => in_array(FacebookPostUrl::inspect($get('url'))['type'] ?? null, ['unresolved_share', 'reel'], true)
                    ? 'A direct public post or video permalink may be required. The original link will remain available.'
                    : 'Paste a public Facebook post or video URL. Private, deleted or restricted content may not display.')
                ->required()
                ->live(onBlur: true)
                ->afterStateUpdated(function (?string $state, Set $set): void {
                    $url = FacebookPostUrl::inspect($state);
                    $share = ($url['type'] ?? null) === 'unresolved_share';
                    $set('resolved_source', $share ? $url['url'] : null);
                    $set('resolved_url', $share ? app(FacebookShareResolver::class)->resolve($url['url']) : null);
                })
                ->rule(fn (): \Closure => fn (string $attribute, mixed $value, \Closure $fail) => FacebookPostUrl::inspect($value) === null
                    ? $fail('Enter a supported Facebook URL.') : null),
            Hidden::make('resolved_url'),
            Hidden::make('resolved_source'),
            Select::make('height_preset')
                ->label('Embed Height')
                ->options([
                    'small' => 'Small — 400px',
                    'medium' => 'Medium — 550px',
                    'large' => 'Large — 700px',
                    'extra_large' => 'Extra Large — 900px',
                    'custom' => 'Custom',
                ])
                ->default('large')
                ->required()
                ->live(),
            TextInput::make('custom_height')
                ->label('Custom height (px)')
                ->integer()
                ->minValue(300)
                ->maxValue(1500)
                ->required(fn (Get $get): bool => $get('height_preset') === 'custom')
                ->visible(fn (Get $get): bool => $get('height_preset') === 'custom'),
        ]);
    }

    public static function getPreviewLabel(array $config): string
    {
        $type = FacebookPostUrl::inspect($config['url'] ?? null)['type'] ?? 'post';

        return 'Facebook '.match ($type) {
            'video' => 'Video', 'reel' => 'Reel', 'unresolved_share' => 'Share', default => 'Post',
        }.' ('.static::height($config).'px)';
    }

    public static function toPreviewHtml(array $config): ?string
    {
        $source = FacebookPostUrl::inspect($config['url'] ?? null);
        if ($source === null) {
            return null;
        }

        $resolved = static::resolved($source, $config);
        $message = $resolved === null ? 'A direct public permalink may be required to show this embed.' : 'Embed type: '.$resolved['type'];

        return '<div><strong>ⓕ Facebook Post / Video</strong><br><span>Embed height: '.static::height($config).'px</span><br><span>'.e($message).'</span><br><span>'.e($source['url']).'</span><br><a href="'.e($source['url']).'" target="_blank" rel="noopener noreferrer">View on Facebook</a></div>';
    }

    public static function toHtml(array $config, array $data): ?string
    {
        $source = FacebookPostUrl::inspect($config['url'] ?? null);
        if ($source === null) {
            return null;
        }

        $resolved = static::resolved($source, $config);
        $fallback = '<figcaption><a href="'.e($source['url']).'" target="_blank" rel="noopener noreferrer">'.($source['type'] === 'unresolved_share' || $source['type'] === 'reel' ? 'View on Facebook' : 'View original post on Facebook').'</a></figcaption>';
        if ($resolved === null) {
            return '<figure class="ds-article-embed ds-article-embed--facebook">'.$fallback.'</figure>';
        }

        $video = $resolved['type'] === 'video';
        $src = 'https://www.facebook.com/plugins/'.($video ? 'video' : 'post').'.php?'.http_build_query([
            'href' => $resolved['url'], 'show_text' => $video ? 'false' : 'true', 'width' => '500',
        ], '', '&', PHP_QUERY_RFC3986);

        return '<figure class="ds-article-embed ds-article-embed--facebook'.($video ? ' ds-article-embed--facebook-video' : '').'"><iframe class="ds-article-facebook-frame" src="'.e($src).'" title="Facebook '.($video ? 'video' : 'post').'" loading="lazy" width="500" height="'.static::height($config).'"'.($video ? ' allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen' : '').'></iframe>'.$fallback.'</figure>';
    }

    /** @param array{type: string, url: string} $source
     * @return array{type: string, url: string}|null
     */
    private static function resolved(array $source, array $config): ?array
    {
        if (in_array($source['type'], ['post', 'video'], true)) {
            return $source;
        }

        if ($source['type'] !== 'unresolved_share') {
            return null;
        }

        if (($config['resolved_source'] ?? null) !== $source['url']) {
            return null;
        }

        $resolved = FacebookPostUrl::inspect($config['resolved_url'] ?? null);

        return in_array($resolved['type'] ?? null, ['post', 'video'], true) ? $resolved : null;
    }

    public static function height(array $config): int
    {
        $preset = $config['height_preset'] ?? 'large';
        if (! is_string($preset)) {
            return self::HEIGHTS['large'];
        }

        if ($preset !== 'custom') {
            return self::HEIGHTS[$preset] ?? self::HEIGHTS['large'];
        }

        $custom = $config['custom_height'] ?? null;

        return (is_int($custom) || (is_string($custom) && preg_match('/^[0-9]{3,4}$/', $custom)))
            && (int) $custom >= 300 && (int) $custom <= 1500
                ? (int) $custom
                : self::HEIGHTS['large'];
    }
}
