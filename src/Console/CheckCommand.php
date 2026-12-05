<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\Console;

use Illuminate\Console\Command;
use SignDocsBrasil\Api\Errors\SignDocsBrasilException;
use SignDocsBrasil\Api\TokenCache\InMemoryTokenCache;
use SignDocsBrasil\Laravel\SignDocsBrasilFactory;

final class CheckCommand extends Command
{
    protected $signature = 'signdocsbrasil:check';

    protected $description = 'Testa as credenciais da SignDocs Brasil: obtém um token e mostra ambiente e escopos concedidos';

    public function handle(SignDocsBrasilFactory $factory): int
    {
        try {
            $environment = $factory->environment();
            $baseUrl = $factory->baseUrl();
            $clientId = $factory->clientId();
            $authMode = $factory->authMode();
            // Fresh in-memory cache: always performs a real token request.
            $auth = $factory->makeAuthHandler(new InMemoryTokenCache());
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $rows = [
            ['Ambiente', $environment],
            ['URL da API', $baseUrl],
            ['Client ID', self::mask($clientId)],
            ['Autenticação', $authMode],
            ['Escopos pedidos', implode(' ', $factory->scopes())],
        ];

        try {
            $token = $auth->getAccessToken();
        } catch (SignDocsBrasilException $e) {
            $this->table(['Item', 'Valor'], $rows);
            $this->error('Falha ao obter token: ' . self::redact($e->getMessage()));

            return self::FAILURE;
        }

        $claims = self::claims($token);
        $scopes = $claims['scopes'] ?? (isset($claims['scope']) ? explode(' ', (string) $claims['scope']) : null);

        $rows[] = ['Token', 'OK'];
        $rows[] = ['Escopos concedidos', is_array($scopes) ? implode(' ', array_map('strval', $scopes)) : '(não informado)'];
        if (isset($claims['tenantId'])) {
            $rows[] = ['Tenant', (string) $claims['tenantId']];
        }
        if (isset($claims['credentialMode'])) {
            $rows[] = ['Modo da credencial', (string) $claims['credentialMode']];
        }
        if (isset($claims['exp'])) {
            $rows[] = ['Token expira em', date('Y-m-d H:i:s T', (int) $claims['exp'])];
        }

        $this->table(['Item', 'Valor'], $rows);

        if (($claims['credentialMode'] ?? null) === 'SANDBOX' && $environment === 'prod') {
            $this->warn('Credencial SANDBOX em ambiente prod: confira SIGNDOCSBRASIL_ENVIRONMENT.');
        }

        $this->info('Credenciais válidas.');

        return self::SUCCESS;
    }

    /**
     * Reads the access token's claims for display. Not a verification: the
     * token came straight from the authorization server over TLS.
     *
     * @return array<string, mixed>
     */
    private static function claims(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return [];
        }

        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $claims = $json === false ? null : json_decode($json, true);

        return is_array($claims) ? $claims : [];
    }

    private static function mask(string $value): string
    {
        return strlen($value) <= 8 ? str_repeat('*', strlen($value)) : substr($value, 0, 6) . '…' . substr($value, -2);
    }

    /** Guzzle messages may echo the request; never let a form body reach the terminal. */
    private static function redact(string $message): string
    {
        return (string) preg_replace('/(client_secret|client_assertion)=[^&\s]+/i', '$1=[redacted]', $message);
    }
}
