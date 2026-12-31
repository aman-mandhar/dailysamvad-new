<?php

namespace App\Support;

class FacebookPostUrl
{
    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) > 2048 || preg_match('/[\x00-\x20\x7F<>"\'`]/', $value)) {
            return null;
        }

        $parts = parse_url($value);
        if ($parts === false || ($parts['scheme'] ?? null) !== 'https'
            || ! in_array(strtolower($parts['host'] ?? ''), ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'mobile.facebook.com'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])) {
            return null;
        }

        $path = $parts['path'] ?? '';
        $query = [];
        parse_str($parts['query'] ?? '', $query);

        if (in_array($path, ['/permalink.php', '/story.php'], true)) {
            if (! self::identifier($query['story_fbid'] ?? null) || ! self::identifier($query['id'] ?? null)) {
                return null;
            }

            return 'https://www.facebook.com'.$path.'?'.http_build_query([
                'story_fbid' => $query['story_fbid'], 'id' => $query['id'],
            ], '', '&', PHP_QUERY_RFC3986);
        }

        if ($path === '/photo.php' || $path === '/photo') {
            if (! self::identifier($query['fbid'] ?? null)) {
                return null;
            }

            return 'https://www.facebook.com/photo.php?'.http_build_query(['fbid' => $query['fbid']], '', '&', PHP_QUERY_RFC3986);
        }

        if (preg_match('#^/([A-Za-z0-9][A-Za-z0-9._-]{0,127})/(posts|videos|photos)/([A-Za-z0-9_-]{1,128})/?$#', $path, $matches)) {
            return 'https://www.facebook.com/'.$matches[1].'/'.$matches[2].'/'.$matches[3];
        }

        return null;
    }

    private static function identifier(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9_-]{1,128}$/', $value) === 1;
    }
}
