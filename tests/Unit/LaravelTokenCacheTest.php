<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\Tests\Unit;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use PHPUnit\Framework\TestCase;
use SignDocsBrasil\Api\TokenCache\CachedToken;
use SignDocsBrasil\Laravel\TokenCache\LaravelTokenCache;

final class LaravelTokenCacheTest extends TestCase
{
    public function test_round_trip(): void
    {
        $cache = new LaravelTokenCache(new Repository(new ArrayStore()));
        $cache->set('k', new CachedToken('tok', microtime(true) + 600));

        $got = $cache->get('k');
        self::assertNotNull($got);
        self::assertSame('tok', $got->accessToken);
    }

    public function test_missing_and_expired_return_null(): void
    {
        $repo = new Repository(new ArrayStore());
        $cache = new LaravelTokenCache($repo);

        self::assertNull($cache->get('nope'));

        // An already-expired token is not stored at all.
        $cache->set('old', new CachedToken('tok', microtime(true) - 1));
        self::assertNull($repo->get('signdocsbrasil:old'));

        // A stale entry written by someone else is ignored.
        $repo->put('signdocsbrasil:stale', ['access_token' => 'x', 'expires_at' => microtime(true) - 5], 60);
        self::assertNull($cache->get('stale'));
    }

    public function test_delete_and_prefix(): void
    {
        $repo = new Repository(new ArrayStore());
        $cache = new LaravelTokenCache($repo, 'myapp');
        $cache->set('k', new CachedToken('tok', microtime(true) + 600));

        self::assertIsArray($repo->get('myapp:k'));
        $cache->delete('k');
        self::assertNull($cache->get('k'));
        $cache->delete('k'); // idempotent
    }

    public function test_garbage_entry_is_ignored(): void
    {
        $repo = new Repository(new ArrayStore());
        $repo->put('signdocsbrasil:k', 'not-an-array', 60);

        self::assertNull((new LaravelTokenCache($repo))->get('k'));
    }
}
