<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\Tests\Feature;

use SignDocsBrasil\Api\Resources\EnvelopesResource;
use SignDocsBrasil\Api\Resources\SigningSessionsResource;
use SignDocsBrasil\Api\SignDocsBrasilClient;
use SignDocsBrasil\Laravel\Exceptions\InvalidConfigurationException;
use SignDocsBrasil\Laravel\Facades\SignDocsBrasil;
use SignDocsBrasil\Laravel\SignDocsBrasilFactory;
use SignDocsBrasil\Laravel\SignDocsBrasilManager;
use SignDocsBrasil\Laravel\Tests\TestCase;
use SignDocsBrasil\Laravel\TokenCache\LaravelTokenCache;

final class ServiceProviderTest extends TestCase
{
    public function test_config_is_merged_with_defaults(): void
    {
        self::assertSame('signdocsbrasil/webhook', config('signdocsbrasil.webhooks.path'));
        self::assertSame(300, config('signdocsbrasil.webhooks.tolerance'));
        self::assertFalse((bool) config('signdocsbrasil.webhooks.enabled'));
    }

    public function test_webhook_route_is_opt_in(): void
    {
        self::assertNull(\Illuminate\Support\Facades\Route::getRoutes()->getByName('signdocsbrasil.webhook'));
        $this->post('/signdocsbrasil/webhook')->assertNotFound();
    }

    public function test_client_is_a_singleton(): void
    {
        $a = $this->app->make(SignDocsBrasilClient::class);

        self::assertInstanceOf(SignDocsBrasilClient::class, $a);
        self::assertSame($a, $this->app->make(SignDocsBrasilClient::class));
        self::assertSame($this->app->make(SignDocsBrasilManager::class), $this->app->make('signdocsbrasil'));
    }

    public function test_environment_selects_base_url(): void
    {
        $config = $this->app->make(SignDocsBrasilFactory::class)->makeConfig();
        self::assertSame('https://api-hml.signdocs.com.br', $config->baseUrl);
        self::assertSame(self::CLIENT_SECRET, $config->clientSecret);
        self::assertNull($config->privateKey);

        self::assertSame('https://api.signdocs.com.br', $this->factory(['environment' => 'PROD'])->baseUrl());
        self::assertSame('https://proxy.local', $this->factory(['base_url' => 'https://proxy.local/'])->baseUrl());
    }

    public function test_invalid_environment_throws(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->factory(['environment' => 'staging'])->makeConfig();
    }

    public function test_missing_credentials_fail_only_when_resolved(): void
    {
        config(['signdocsbrasil.client_id' => null]);
        $this->app->forgetInstance(SignDocsBrasilFactory::class);
        $this->app->forgetInstance(SignDocsBrasilClient::class);

        // Booting and resolving the facade root does not touch credentials.
        self::assertInstanceOf(SignDocsBrasilManager::class, $this->app->make('signdocsbrasil'));

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('SIGNDOCSBRASIL_CLIENT_ID');
        $this->app->make(SignDocsBrasilClient::class);
    }

    public function test_missing_secret_throws(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->factory(['client_secret' => ''])->makeConfig();
    }

    public function test_private_key_jwt_from_path(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $pem);
        $path = tempnam(sys_get_temp_dir(), 'sdb');
        file_put_contents($path, $pem);

        try {
            $factory = $this->factory(['client_secret' => null, 'private_key_path' => $path, 'kid' => 'kid-1']);
            $config = $factory->makeConfig();

            self::assertSame('private_key_jwt', $factory->authMode());
            self::assertNull($config->clientSecret);
            self::assertSame($pem, $config->privateKey);
            self::assertSame('kid-1', $config->kid);
        } finally {
            @unlink($path);
        }
    }

    public function test_private_key_requires_kid(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('SIGNDOCSBRASIL_KID');
        $this->factory(['private_key' => "-----BEGIN EC PRIVATE KEY-----\\nabc\\n-----END EC PRIVATE KEY-----"])->makeConfig();
    }

    public function test_token_cache_uses_laravel_cache(): void
    {
        self::assertInstanceOf(LaravelTokenCache::class, $this->app->make(SignDocsBrasilFactory::class)->makeConfig()->tokenCache);
        self::assertNull($this->factory(['token_cache' => ['enabled' => false]])->makeConfig()->tokenCache);
    }

    public function test_cached_token_is_reused_and_key_has_no_secret(): void
    {
        $this->seedToken('tok-from-cache');
        $this->fakeHttp(self::jsonResponse(['webhooks' => []]));

        $this->app->make(SignDocsBrasilClient::class)->webhooks->list();

        self::assertCount(1, $this->history, 'no token request: the cached token was used');
        self::assertSame('Bearer tok-from-cache', $this->history[0]['request']->getHeaderLine('Authorization'));

        $store = $this->app['cache']->store()->getStore();
        $keys = array_keys((fn () => $this->storage)->call($store));
        self::assertCount(1, $keys);
        self::assertStringStartsWith('signdocsbrasil:signdocs.oauth.', $keys[0]);
        self::assertStringNotContainsString(self::CLIENT_SECRET, $keys[0]);
        self::assertStringNotContainsString(self::CLIENT_ID, $keys[0]);
    }

    public function test_facade_exposes_resources(): void
    {
        self::assertInstanceOf(SigningSessionsResource::class, SignDocsBrasil::signingSessions());
        self::assertInstanceOf(EnvelopesResource::class, SignDocsBrasil::envelopes());
        self::assertSame($this->app->make(SignDocsBrasilClient::class), SignDocsBrasil::client());
    }

    public function test_facade_call_hits_the_api(): void
    {
        $this->seedToken();
        $this->fakeHttp(self::jsonResponse([
            'sessionId' => 'ss_1', 'transactionId' => 'tx_1', 'status' => 'ACTIVE',
            'url' => 'https://sign-hml.signdocs.com.br/s/ss_1', 'clientSecret' => 'cs_1',
            'expiresAt' => '2026-12-05T00:00:00Z', 'createdAt' => '2026-12-04T00:00:00Z',
        ], 201));

        $session = SignDocsBrasil::signingSessions()->create(new \SignDocsBrasil\Api\Models\CreateSigningSessionRequest(
            purpose: 'DOCUMENT_SIGNATURE',
            policy: new \SignDocsBrasil\Api\Models\Policy(profile: 'CLICK_ONLY'),
            signer: new \SignDocsBrasil\Api\Models\Signer(name: 'Maria', userExternalId: 'u-1', email: 'maria@example.com', cpf: '52998224725'),
            owner: new \SignDocsBrasil\Api\Models\Owner(email: 'ops@example.com'),
        ));

        self::assertSame('ss_1', $session->sessionId);
        $request = $this->history[0]['request'];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/v1/signing-sessions', $request->getUri()->getPath());
        $body = json_decode((string) $request->getBody(), true);
        self::assertSame('ops@example.com', $body['owner']['email']);
    }

    /** @param array<string, mixed> $overrides */
    private function factory(array $overrides): SignDocsBrasilFactory
    {
        return new SignDocsBrasilFactory($this->app, array_replace(config('signdocsbrasil'), $overrides));
    }
}
