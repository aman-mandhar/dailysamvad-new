<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Http;
use Throwable;

class FacebookShareResolver
{
    /** @param Closure(string): array<int, string>|null $lookup */
    public function __construct(private readonly ?Closure $lookup = null) {}

    public function resolve(string $url): ?string
    {
        $source = FacebookPostUrl::inspect($url);
        if ($source === null || $source['type'] !== 'unresolved_share' || ! extension_loaded('curl')) {
            return null;
        }

        $current = $source['url'];

        for ($hop = 0; $hop < 3; $hop++) {
            $host = strtolower((string) parse_url($current, PHP_URL_HOST));
            $addresses = $this->lookup ? ($this->lookup)($host) : gethostbynamel($host);
            if (! is_array($addresses) || $addresses === [] || count($addresses) > 16) {
                return null;
            }

            foreach ($addresses as $address) {
                if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return null;
                }
            }

            try {
                $response = Http::withoutRedirecting()
                    ->connectTimeout(2)
                    ->timeout(4)
                    ->withOptions([
                        'stream' => true,
                        'curl' => [CURLOPT_RESOLVE => [$host.':443:'.$addresses[0]]],
                    ])
                    ->head($current);
            } catch (Throwable) {
                return null;
            }

            $status = $response->status();
            $location = $response->header('Location');
            $response->toPsrResponse()->getBody()->close();

            if (! in_array($status, [301, 302, 303, 307, 308], true)) {
                return null;
            }

            if (! is_string($location) || $location === '' || strlen($location) > 2048) {
                return null;
            }

            if (str_starts_with($location, '/') && ! str_starts_with($location, '//')) {
                $location = 'https://'.$host.$location;
            }

            $destination = FacebookPostUrl::inspect($location);
            if ($destination === null) {
                return null;
            }

            if (in_array($destination['type'], ['post', 'video'], true)) {
                return $destination['url'];
            }

            if ($destination['type'] !== 'unresolved_share') {
                return null;
            }

            $current = $destination['url'];
        }

        return null;
    }
}
