<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\TokenCache;

use Illuminate\Contracts\Cache\Repository;
use SignDocsBrasil\Api\TokenCache\CachedToken;
use SignDocsBrasil\Api\TokenCache\TokenCacheInterface;

/**
 * Stores the SDK's OAuth2 access token in a Laravel cache store, so the token
 * is shared by every request and queue worker instead of being fetched once
 * per PHP process.
 *
 * The key comes from the SDK (a hash of client ID + base URL + scopes) and
 * never contains the client secret.
 */
final class LaravelTokenCache implements TokenCacheInterface
{
    public function __construct(
        private readonly Repository $store,
        private readonly string $prefix = 'signdocsbrasil',
    ) {
    }

    public function get(string $key): ?CachedToken
    {
        try {
            $entry = $this->store->get($this->key($key));
        } catch (\Throwable) {
            return null;
        }

        if (!is_array($entry) || !isset($entry['access_token'], $entry['expires_at'])) {
            return null;
        }

        $token = new CachedToken((string) $entry['access_token'], (float) $entry['expires_at']);

        return $token->isExpired(microtime(true), skewSeconds: 0) ? null : $token;
    }

    public function set(string $key, CachedToken $token): void
    {
        $ttl = (int) floor($token->expiresAt - microtime(true));
        if ($ttl <= 0) {
            return;
        }

        try {
            $this->store->put($this->key($key), [
                'access_token' => $token->accessToken,
                'expires_at' => $token->expiresAt,
            ], $ttl);
        } catch (\Throwable) {
            // A cache outage must not break API calls: the SDK still holds the token for this call.
        }
    }

    public function delete(string $key): void
    {
        try {
            $this->store->forget($this->key($key));
        } catch (\Throwable) {
        }
    }

    public function key(string $key): string
    {
        return $this->prefix . ':' . $key;
    }
}
