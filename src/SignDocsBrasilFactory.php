<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel;

use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Container\Container;
use Psr\Log\LoggerInterface;
use SignDocsBrasil\Api\AuthHandler;
use SignDocsBrasil\Api\Config;
use SignDocsBrasil\Api\SignDocsBrasilClient;
use SignDocsBrasil\Api\TokenCache\TokenCacheInterface;
use SignDocsBrasil\Laravel\Exceptions\InvalidConfigurationException;
use SignDocsBrasil\Laravel\TokenCache\LaravelTokenCache;

/**
 * Builds the PHP SDK client (and, for diagnostics, an AuthHandler) from the
 * package configuration.
 */
final class SignDocsBrasilFactory
{
    /**
     * Container key of an optional, pre-configured Guzzle client. When bound,
     * it is passed to the SDK (proxy, custom middleware, tests). It MUST have
     * `base_uri` set to the API base URL and `http_errors => false`.
     */
    public const GUZZLE_BINDING = 'signdocsbrasil.guzzle';

    public const BASE_URLS = [
        'prod' => 'https://api.signdocs.com.br',
        'hml' => 'https://api-hml.signdocs.com.br',
    ];

    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly Container $app,
        private readonly array $config,
    ) {
    }

    public function make(): SignDocsBrasilClient
    {
        return new SignDocsBrasilClient($this->makeConfig());
    }

    public function makeConfig(): Config
    {
        [$clientSecret, $privateKey, $kid] = $this->credentials();

        return new Config(
            clientId: $this->clientId(),
            clientSecret: $clientSecret,
            privateKey: $privateKey,
            kid: $kid,
            baseUrl: $this->baseUrl(),
            timeout: (int) ($this->config['timeout'] ?? Config::DEFAULT_TIMEOUT),
            maxRetries: (int) ($this->config['max_retries'] ?? Config::DEFAULT_MAX_RETRIES),
            scopes: $this->scopes(),
            logger: $this->logger(),
            guzzle: $this->guzzle(),
            tokenCache: $this->tokenCache(),
        );
    }

    /**
     * A standalone AuthHandler with the same credentials as the client. Used by
     * `signdocsbrasil:check` to force a fresh token request.
     */
    public function makeAuthHandler(?TokenCacheInterface $cache = null): AuthHandler
    {
        $config = $this->makeConfig();

        return new AuthHandler(
            clientId: $config->clientId,
            clientSecret: $config->clientSecret,
            privateKey: $config->privateKey,
            kid: $config->kid,
            baseUrl: $config->baseUrl,
            scopes: $config->scopes,
            guzzle: $this->guzzle(),
            cache: $cache,
        );
    }

    public function environment(): string
    {
        $env = strtolower((string) ($this->config['environment'] ?? 'hml'));

        if (!array_key_exists($env, self::BASE_URLS)) {
            throw new InvalidConfigurationException(
                "SIGNDOCSBRASIL_ENVIRONMENT inválido: \"{$env}\". Use \"hml\" ou \"prod\"."
            );
        }

        return $env;
    }

    public function baseUrl(): string
    {
        $override = $this->config['base_url'] ?? null;
        if (is_string($override) && $override !== '') {
            return rtrim($override, '/');
        }

        return self::BASE_URLS[$this->environment()];
    }

    public function authMode(): string
    {
        return $this->credentials()[1] !== null ? 'private_key_jwt' : 'client_secret';
    }

    /** @return string[] */
    public function scopes(): array
    {
        $scopes = $this->config['scopes'] ?? null;

        return is_array($scopes) && $scopes !== [] ? array_values(array_map('strval', $scopes)) : Config::DEFAULT_SCOPES;
    }

    public function clientId(): string
    {
        $id = (string) ($this->config['client_id'] ?? '');
        if ($id === '') {
            throw new InvalidConfigurationException(
                'SignDocs Brasil: defina SIGNDOCSBRASIL_CLIENT_ID no .env (config signdocsbrasil.client_id).'
            );
        }

        return $id;
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string} [clientSecret, privateKey, kid] */
    private function credentials(): array
    {
        $privateKey = $this->privateKey();
        if ($privateKey !== null) {
            $kid = (string) ($this->config['kid'] ?? '');
            if ($kid === '') {
                throw new InvalidConfigurationException(
                    'SignDocs Brasil: SIGNDOCSBRASIL_KID é obrigatório com chave privada (private_key_jwt).'
                );
            }

            return [null, $privateKey, $kid];
        }

        $secret = (string) ($this->config['client_secret'] ?? '');
        if ($secret === '') {
            throw new InvalidConfigurationException(
                'SignDocs Brasil: defina SIGNDOCSBRASIL_CLIENT_SECRET ou SIGNDOCSBRASIL_PRIVATE_KEY_PATH + SIGNDOCSBRASIL_KID.'
            );
        }

        return [$secret, null, null];
    }

    private function privateKey(): ?string
    {
        $inline = $this->config['private_key'] ?? null;
        if (is_string($inline) && trim($inline) !== '') {
            // .env cannot hold real newlines; accept "\n" escapes.
            return str_replace('\n', "\n", $inline);
        }

        $path = $this->config['private_key_path'] ?? null;
        if (!is_string($path) || $path === '') {
            return null;
        }

        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidConfigurationException(
                'SignDocs Brasil: arquivo de chave privada não encontrado ou ilegível (SIGNDOCSBRASIL_PRIVATE_KEY_PATH).'
            );
        }

        return (string) file_get_contents($path);
    }

    private function guzzle(): ?GuzzleClient
    {
        return $this->app->bound(self::GUZZLE_BINDING) ? $this->app->make(self::GUZZLE_BINDING) : null;
    }

    private function logger(): ?LoggerInterface
    {
        $channel = $this->config['log_channel'] ?? null;
        if (!is_string($channel) || $channel === '') {
            return null;
        }

        return $this->app->make('log')->channel($channel);
    }

    private function tokenCache(): ?TokenCacheInterface
    {
        $cfg = $this->config['token_cache'] ?? [];
        if (!filter_var($cfg['enabled'] ?? true, FILTER_VALIDATE_BOOL)) {
            return null; // SDK default: in-memory, per process
        }

        $store = $this->app->make(CacheFactory::class)->store($cfg['store'] ?? null);

        return new LaravelTokenCache($store, (string) ($cfg['prefix'] ?? 'signdocsbrasil'));
    }
}
