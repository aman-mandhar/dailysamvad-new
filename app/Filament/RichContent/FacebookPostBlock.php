<?php

namespace App\Filament\RichContent;

use App\Support\FacebookPostUrl;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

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
        return 'ⓕ Facebook Post';
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action->schema([
            TextInput::make('url')
                ->label('Facebook Post URL')
                ->placeholder('https://www.facebook.com/page/posts/123456789')
                ->helperText('Paste the URL of a public Facebook post. Private, deleted or restricted posts may not be displayed.')
                ->required()
                ->rule(fn (): \Closure => fn (string $attribute, mixed $value, \Closure $fail) => FacebookPostUrl::normalize($value) === null
                    ? $fail('Enter a supported Facebook post URL.') : null),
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
        return 'Facebook Post ('.static::height($config).'px)';
    }

    public static function toPreviewHtml(array $config): ?string
    {
        $url = FacebookPostUrl::normalize($config['url'] ?? null);

        return $url ? '<div><strong>ⓕ Facebook Post</strong><br><span>Embed height: '.static::height($config).'px</span><br><span>'.e($url).'</span><br><a href="'.e($url).'" target="_blank" rel="noopener noreferrer">View original post on Facebook</a></div>' : null;
    }

    public static function toHtml(array $config, array $data): ?string
    {
        $url = FacebookPostUrl::normalize($config['url'] ?? null);
        if (! $url) {
            return null;
        }

        $src = 'https://www.facebook.com/plugins/post.php?'.http_build_query([
            'href' => $url, 'show_text' => 'true', 'width' => '500',
        ], '', '&', PHP_QUERY_RFC3986);

        return '<figure class="ds-article-embed ds-article-embed--facebook"><iframe class="ds-article-facebook-frame" src="'.e($src).'" title="Facebook post" loading="lazy" width="500" height="'.static::height($config).'"></iframe><figcaption><a href="'.e($url).'" target="_blank" rel="noopener noreferrer">View original post on Facebook</a></figcaption></figure>';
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
