<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\Tests;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Orchestra\Testbench\TestCase as Orchestra;
use SignDocsBrasil\Api\AuthHandler;
use SignDocsBrasil\Api\Config;
use SignDocsBrasil\Laravel\Facades\SignDocsBrasil;
use SignDocsBrasil\Laravel\SignDocsBrasilFactory;
use SignDocsBrasil\Laravel\SignDocsBrasilServiceProvider;

abstract class TestCase extends Orchestra
{
    protected const CLIENT_ID = 'cli_test_0123456789';
    protected const CLIENT_SECRET = 'super-secret-value-never-printed';
    protected const WEBHOOK_SECRET = 'whsec_test_secret';
    protected const HML = 'https://api-hml.signdocs.com.br';

    /** @var array<int, array{request: \Psr\Http\Message\RequestInterface}> */
    protected array $history = [];

    protected ?MockHandler $mock = null;

    protected function getPackageProviders($app): array
    {
        return [SignDocsBrasilServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['SignDocsBrasil' => SignDocsBrasil::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('signdocsbrasil.client_id', self::CLIENT_ID);
        $app['config']->set('signdocsbrasil.client_secret', self::CLIENT_SECRET);
        $app['config']->set('signdocsbrasil.environment', 'hml');
        $app['config']->set('signdocsbrasil.max_retries', 0);
        $app['config']->set('signdocsbrasil.webhooks.secret', self::WEBHOOK_SECRET);
    }

    /** Route every SDK HTTP call (API and token) through a Guzzle mock. */
    protected function fakeHttp(Response ...$responses): void
    {
        $this->history = [];
        $this->mock = new MockHandler($responses);
        $stack = HandlerStack::create($this->mock);
        $stack->push(Middleware::history($this->history));

        $this->app->instance(SignDocsBrasilFactory::GUZZLE_BINDING, new GuzzleClient([
            'handler' => $stack,
            'base_uri' => self::HML . '/',
            'http_errors' => false,
        ]));
    }

    /**
     * Put a valid access token in the Laravel cache, as a previous request would
     * have. The SDK client builds its own Guzzle for the token endpoint, so API
     * tests start with a cached token instead of a mocked token response.
     */
    protected function seedToken(string $token = 'cached-access-token'): void
    {
        $key = AuthHandler::deriveCacheKey(self::CLIENT_ID, self::HML, Config::DEFAULT_SCOPES);
        $this->app['cache']->store()->put('signdocsbrasil:' . $key, [
            'access_token' => $token,
            'expires_at' => microtime(true) + 900,
        ], 900);
    }

    /** @param array<string, mixed> $body */
    protected static function jsonResponse(array $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $claims */
    protected static function fakeJwt(array $claims): string
    {
        $b64 = static fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

        return $b64('{"alg":"ES256","typ":"JWT"}') . '.' . $b64(json_encode($claims, JSON_THROW_ON_ERROR)) . '.' . $b64('sig');
    }
}
