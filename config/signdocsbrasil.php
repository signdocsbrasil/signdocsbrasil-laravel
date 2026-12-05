<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Credenciais OAuth2
    |--------------------------------------------------------------------------
    |
    | Gere as credenciais no painel da SignDocs Brasil (Integrações > API).
    | Use client_secret OU chave privada ES256 (private_key_jwt). Se uma chave
    | privada for configurada, ela tem precedência sobre o client_secret.
    |
    */

    'client_id' => env('SIGNDOCSBRASIL_CLIENT_ID'),

    'client_secret' => env('SIGNDOCSBRASIL_CLIENT_SECRET'),

    // private_key_jwt (ES256): caminho do PEM ou o PEM inline, mais o kid.
    'private_key_path' => env('SIGNDOCSBRASIL_PRIVATE_KEY_PATH'),
    'private_key' => env('SIGNDOCSBRASIL_PRIVATE_KEY'),
    'kid' => env('SIGNDOCSBRASIL_KID'),

    /*
    |--------------------------------------------------------------------------
    | Ambiente
    |--------------------------------------------------------------------------
    |
    | "hml" (homologação, https://api-hml.signdocs.com.br) ou
    | "prod" (produção, https://api.signdocs.com.br). base_url sobrescreve
    | a URL derivada do ambiente (raramente necessário).
    |
    */

    'environment' => env('SIGNDOCSBRASIL_ENVIRONMENT', 'hml'),

    'base_url' => env('SIGNDOCSBRASIL_BASE_URL'),

    /*
    |--------------------------------------------------------------------------
    | Cliente HTTP
    |--------------------------------------------------------------------------
    */

    'timeout' => (int) env('SIGNDOCSBRASIL_TIMEOUT', 30),

    'max_retries' => (int) env('SIGNDOCSBRASIL_MAX_RETRIES', 5),

    // null = escopos padrão do SDK. Ex.: ['transactions:read', 'transactions:write']
    'scopes' => null,

    // Canal de log (config/logging.php) para o log de requisições do SDK.
    // O SDK registra só método, caminho, status e duração; nunca tokens ou corpos.
    'log_channel' => env('SIGNDOCSBRASIL_LOG_CHANNEL'),

    /*
    |--------------------------------------------------------------------------
    | Cache do token de acesso
    |--------------------------------------------------------------------------
    |
    | O token OAuth2 é guardado no cache do Laravel para valer entre requisições
    | e workers de fila. A chave é derivada (hash) do client_id, da URL e dos
    | escopos; nunca contém o segredo. O valor guardado é o token de acesso:
    | use um store que não seja compartilhado com terceiros.
    |
    */

    'token_cache' => [
        'enabled' => env('SIGNDOCSBRASIL_TOKEN_CACHE', true),
        'store' => env('SIGNDOCSBRASIL_TOKEN_CACHE_STORE'),
        'prefix' => 'signdocsbrasil',
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | Quando habilitado, registra POST /{path}, que verifica a assinatura
    | HMAC-SHA256 (cabeçalhos X-SignDocs-Signature e X-SignDocs-Timestamp)
    | e dispara eventos Laravel. O segredo é o "secret" devolvido UMA vez
    | no registro do webhook (php artisan signdocsbrasil:webhook:register).
    |
    */

    'webhooks' => [
        'enabled' => env('SIGNDOCSBRASIL_WEBHOOKS_ENABLED', false),
        'path' => env('SIGNDOCSBRASIL_WEBHOOK_PATH', 'signdocsbrasil/webhook'),
        'secret' => env('SIGNDOCSBRASIL_WEBHOOK_SECRET'),
        // Idade máxima (segundos) do X-SignDocs-Timestamp aceita.
        'tolerance' => (int) env('SIGNDOCSBRASIL_WEBHOOK_TOLERANCE', 300),
        // Middleware extra para a rota (ex.: ['throttle:120,1']). A rota não
        // usa o grupo "web", então não passa pela verificação de CSRF.
        'middleware' => [],
    ],

];
