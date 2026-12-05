# SignDocs Brasil para Laravel

> **English:** Official Laravel package for the SignDocs Brasil e-signature API: service provider, facade, Laravel-cache token storage, signed webhook route with events, and artisan commands, on top of the official PHP SDK.

Pacote oficial Laravel para a API da [SignDocs Brasil](https://signdocs.com.br): assinatura eletrônica e digital (ICP-Brasil), envelopes com vários signatários, evidências e webhooks.

É uma camada fina sobre o SDK PHP oficial ([`signdocs-brasil/signdocs-brasil-php`](https://github.com/signdocsbrasil/signdocs-brasil-php)). Todas as chamadas, modelos e exceções são do SDK; o pacote acrescenta:

- `ServiceProvider` com auto-discovery e o `SignDocsBrasilClient` como singleton, montado a partir do `.env`;
- token OAuth2 guardado no cache do Laravel, válido entre requisições e workers de fila;
- facade `SignDocsBrasil`;
- rota de webhook com verificação de assinatura HMAC e eventos Laravel;
- comandos `signdocsbrasil:check`, `signdocsbrasil:webhook:register` e `signdocsbrasil:webhook:list`.

Requisitos: PHP 8.1+ e Laravel 10, 11 ou 12. O Laravel 10 e o 11 já estão fora do suporte de segurança e todas as versões deles têm avisos publicados; o Composer 2.9+ recusa instalá-los sem `audit.block-insecure: false`. Prefira o Laravel 12.

## Instalação

```bash
composer require signdocs-brasil/signdocs-brasil-laravel
```

O provider e a facade são registrados automaticamente. Para publicar o arquivo de configuração (`config/signdocsbrasil.php`):

```bash
php artisan vendor:publish --tag=signdocsbrasil-config
```

> **Aviso de segurança do Composer.** O SDK PHP 2.4.0 ainda exige `firebase/php-jwt ^6.0`, que tem um aviso publicado (CVE-2025-45769, corrigido na 7.0). O Composer 2.9+ bloqueia por padrão pacotes com aviso e a instalação falha com "these were not loaded, because they are affected by security advisories". Até o SDK aceitar a 7.x, inclua no `composer.json` da sua aplicação:
>
> ```json
> "config": { "audit": { "ignore": ["PKSA-y2cr-5h3j-g3ys"] } }
> ```

## Configuração (.env)

```dotenv
SIGNDOCSBRASIL_CLIENT_ID=seu_client_id
SIGNDOCSBRASIL_CLIENT_SECRET=seu_client_secret
SIGNDOCSBRASIL_ENVIRONMENT=hml   # hml (homologação, padrão) ou prod

# Só se usar webhooks (veja abaixo)
SIGNDOCSBRASIL_WEBHOOKS_ENABLED=true
SIGNDOCSBRASIL_WEBHOOK_SECRET=
```

| Variável | Padrão | Descrição |
|---|---|---|
| `SIGNDOCSBRASIL_CLIENT_ID` | | Client ID da credencial de API. |
| `SIGNDOCSBRASIL_CLIENT_SECRET` | | Client secret (autenticação `client_secret`). |
| `SIGNDOCSBRASIL_PRIVATE_KEY_PATH` / `SIGNDOCSBRASIL_PRIVATE_KEY` | | Chave privada ES256 em PEM (arquivo ou inline com `\n`), para `private_key_jwt`. Tem precedência sobre o client secret. |
| `SIGNDOCSBRASIL_KID` | | Key ID, obrigatório com chave privada. |
| `SIGNDOCSBRASIL_ENVIRONMENT` | `hml` | `hml` → `https://api-hml.signdocs.com.br`; `prod` → `https://api.signdocs.com.br`. |
| `SIGNDOCSBRASIL_TOKEN_CACHE_STORE` | store padrão | Store do cache do Laravel para o token de acesso. |
| `SIGNDOCSBRASIL_LOG_CHANNEL` | (nenhum) | Canal de log para o log de requisições do SDK (método, caminho, status e duração; nunca tokens ou corpos). |
| `SIGNDOCSBRASIL_WEBHOOKS_ENABLED` | `false` | Registra a rota de webhook. |
| `SIGNDOCSBRASIL_WEBHOOK_PATH` | `signdocsbrasil/webhook` | Caminho da rota. |
| `SIGNDOCSBRASIL_WEBHOOK_SECRET` | | Segredo devolvido no registro do webhook. |
| `SIGNDOCSBRASIL_WEBHOOK_TOLERANCE` | `300` | Idade máxima, em segundos, do `X-SignDocs-Timestamp`. |

Confira as credenciais:

```bash
php artisan signdocsbrasil:check
```

O comando pede um token novo e mostra ambiente, URL, tenant, modo da credencial (`SANDBOX`/`PRODUCTION`) e escopos concedidos. Nunca imprime o segredo nem o token.

### Cache do token

O token de acesso fica no cache do Laravel (chave `signdocsbrasil:signdocs.oauth.<hash>`, derivada do client ID, da URL e dos escopos; o segredo nunca entra na chave) até expirar. Assim, requisições PHP-FPM e workers de fila reaproveitam o mesmo token em vez de pedir um a cada processo. O valor guardado é o próprio token: use um store que só a sua aplicação lê. Para desligar (volta ao cache em memória do SDK, por processo), `SIGNDOCSBRASIL_TOKEN_CACHE=false`.

## Uso

Use a facade ou injete `SignDocsBrasil\Api\SignDocsBrasilClient`. Os modelos de requisição e resposta são os do SDK (`SignDocsBrasil\Api\Models\*`).

```php
use SignDocsBrasil\Laravel\Facades\SignDocsBrasil;

SignDocsBrasil::signingSessions();   // SigningSessionsResource
SignDocsBrasil::envelopes();         // EnvelopesResource
SignDocsBrasil::documents();         // DocumentsResource
SignDocsBrasil::client();            // SignDocsBrasilClient

// ou por injeção
public function store(\SignDocsBrasil\Api\SignDocsBrasilClient $client)
{
    $client->signingSessions->create(/* ... */);
}
```

### Sessão de assinatura com convite por e-mail

Com `owner`, a própria SignDocs envia o convite para `signer.email` (se for diferente de `owner.email`) e avisa o solicitante por e-mail quando o signatário concluir. Sem `owner`, nenhum e-mail é enviado: você entrega a URL pelos seus canais e acompanha pelos webhooks.

```php
use SignDocsBrasil\Api\Models\CreateSigningSessionRequest;
use SignDocsBrasil\Api\Models\Owner;
use SignDocsBrasil\Api\Models\Policy;
use SignDocsBrasil\Api\Models\Signer;
use SignDocsBrasil\Laravel\Facades\SignDocsBrasil;

$session = SignDocsBrasil::signingSessions()->create(
    new CreateSigningSessionRequest(
        purpose: 'DOCUMENT_SIGNATURE',
        policy: new Policy(profile: 'CLICK_ONLY'),
        signer: new Signer(
            name: 'Maria Souza',
            userExternalId: (string) $cliente->id,
            email: 'maria@exemplo.com.br',
            cpf: '12345678909',
        ),
        document: [
            'content' => base64_encode(file_get_contents(storage_path('app/contrato.pdf'))),
            'filename' => 'contrato.pdf',
        ],
        owner: new Owner(email: 'contratos@suaempresa.com.br', name: 'Equipe de Contratos'),
        returnUrl: route('contratos.assinado'),
    ),
    idempotencyKey: "contrato-{$contrato->id}",
);

$contrato->update([
    'signdocs_session_id' => $session->sessionId,
    'signdocs_transaction_id' => $session->transactionId,
]);

$session->inviteSent; // true: a SignDocs enviou o convite
```

> **Atenção: `url` e `clientSecret` são a credencial do signatário.** Quem tiver a `url` (ou o `clientSecret`) da sessão consegue abrir e assinar no lugar do signatário. Não grave esses valores em log, não os mostre no seu painel administrativo, não os envie a outra pessoa e não os guarde além do necessário. Se você mesmo entrega o link (sem `owner`), envie-o somente ao signatário daquela sessão. Para reenviar o convite use `signingSessions()->resendInvite($sessionId)`; para um link novo, `signingSessions()->link($sessionId)`.

Consultar e cancelar:

```php
$status = SignDocsBrasil::signingSessions()->getStatus($sessionId);
SignDocsBrasil::signingSessions()->cancel($sessionId);
```

### Envelopes (vários signatários)

```php
use SignDocsBrasil\Api\Models\AddEnvelopeSessionRequest;
use SignDocsBrasil\Api\Models\CreateEnvelopeRequest;
use SignDocsBrasil\Api\Models\Owner;
use SignDocsBrasil\Api\Models\Policy;
use SignDocsBrasil\Api\Models\Signer;

$envelope = SignDocsBrasil::envelopes()->create(new CreateEnvelopeRequest(
    signingMode: 'SEQUENTIAL',          // ou PARALLEL
    totalSigners: 2,
    document: ['content' => $pdfBase64, 'filename' => 'contrato.pdf'],
    owner: new Owner(email: 'contratos@suaempresa.com.br'), // cada signatário recebe o próprio convite
    expiresInMinutes: 7 * 24 * 60,
));

foreach ([[1, 'Maria Souza', 'maria@exemplo.com.br', '12345678909'],
          [2, 'João Lima', 'joao@exemplo.com.br', '98765432100']] as [$i, $nome, $email, $cpf]) {
    SignDocsBrasil::envelopes()->addSession($envelope->envelopeId, new AddEnvelopeSessionRequest(
        signer: new Signer(name: $nome, userExternalId: "signatario-{$i}", email: $email, cpf: $cpf),
        policy: new Policy(profile: 'CLICK_ONLY'),
        signerIndex: $i,
    ));
}

$detalhe = SignDocsBrasil::envelopes()->get($envelope->envelopeId);
```

Quando todos assinarem chega o webhook `ENVELOPE.ALL_SIGNED`. O PDF com o carimbo combinado de todos os signatários:

```php
$carimbo = SignDocsBrasil::envelopes()->combinedStamp($envelopeId);
$carimbo->downloadUrl; // URL temporária ($carimbo->expiresIn segundos)
```

### Baixar o PDF assinado

```php
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

$download = SignDocsBrasil::documents()->download($transactionId);

// signedUrl é uma URL pré-assinada e temporária ($download->expiresIn segundos): baixe já, não a guarde.
Storage::put("contratos/{$transactionId}-assinado.pdf", Http::get($download->signedUrl)->body());
```

### Erros

As exceções são do SDK e herdam de `SignDocsBrasil\Api\Errors\SignDocsBrasilException`: `BadRequestException` (400), `UnauthorizedException` (401), `ForbiddenException` (403), `NotFoundException` (404), `ConflictException` (409), `UnprocessableEntityException` (422), `RateLimitException` (429), `AuthenticationException` (falha ao obter token), `ConnectionException` e `TimeoutException`. Erros HTTP trazem o Problem Details em `$e->problemDetail`.

## Webhooks

### 1. Habilite a rota

```dotenv
SIGNDOCSBRASIL_WEBHOOKS_ENABLED=true
```

Isso registra `POST /signdocsbrasil/webhook` (nome `signdocsbrasil.webhook`). A rota fica fora do grupo `web`, portanto sem sessão e sem verificação de CSRF; não é preciso adicioná-la às exceções do `VerifyCsrfToken`.

### 2. Registre o webhook na SignDocs

```bash
php artisan signdocsbrasil:webhook:register https://app.suaempresa.com.br/signdocsbrasil/webhook \
    --events=SIGNING_SESSION.COMPLETED --events=ENVELOPE.ALL_SIGNED --events=TRANSACTION.COMPLETED
```

Sem `--events`, assina todos os eventos, exceto os exclusivos da NT65. O comando mostra **uma única vez** o segredo de assinatura: copie-o para `SIGNDOCSBRASIL_WEBHOOK_SECRET`. Para conferir: `php artisan signdocsbrasil:webhook:list`.

### 3. Verificação

Toda entrega traz `X-SignDocs-Signature` (HMAC-SHA256 em hexadecimal de `"{timestamp}.{corpo}"` com o segredo) e `X-SignDocs-Timestamp` (Unix, segundos). O middleware `VerifySignDocsBrasilWebhookSignature` confere a assinatura com o `WebhookVerifier` do SDK e recusa com **401** assinatura inválida, cabeçalho ausente, segredo não configurado ou timestamp fora da tolerância (300 s). Corpo assinado mas malformado recebe 400. Entregas válidas recebem **200** imediatamente.

### 4. Escute os eventos

Toda entrega válida dispara `SignDocsBrasilWebhookReceived` e, conforme a família do `eventType`, um destes:

| Evento Laravel | Eventos SignDocs |
|---|---|
| `SignDocsBrasilTransactionEvent` | `TRANSACTION.*` |
| `SignDocsBrasilSigningSessionEvent` | `SIGNING_SESSION.*` |
| `SignDocsBrasilEnvelopeEvent` | `ENVELOPE.*` |
| `SignDocsBrasilStepEvent` | `STEP.*` (NT65) |
| `SignDocsBrasilEnrollmentEvent` | `ENROLLMENT.*` |
| `SignDocsBrasilQuotaEvent` | `QUOTA.*` |
| `SignDocsBrasilApiEvent` | `API.*` |

Todos ficam em `SignDocsBrasil\Laravel\Events` e oferecem `id()`, `eventTypeName()`, `eventType()` (enum `SignDocsBrasil\Api\WebhookEventType`), `is()`, `tenantId()`, `transactionId()`, `timestamp()`, `data()` e as propriedades `payload` e `webhookId`.

Faça o trabalho pesado em **listeners enfileirados** (`ShouldQueue`), para a resposta 200 sair rápido. A SignDocs espera até 15 segundos e reenvia em caso de 5xx ou timeout; se o seu endpoint demorar, a mesma entrega pode chegar de novo. O `id()` é o mesmo em todas as tentativas e reenvios: use-o para não processar duas vezes.

```php
namespace App\Listeners;

use App\Models\Contrato;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Cache;
use SignDocsBrasil\Api\WebhookEventType;
use SignDocsBrasil\Laravel\Events\SignDocsBrasilSigningSessionEvent;

class MarcarContratoAssinado implements ShouldQueue
{
    public function handle(SignDocsBrasilSigningSessionEvent $event): void
    {
        if (!$event->is(WebhookEventType::SigningSessionCompleted)) {
            return;
        }

        // Idempotência: a mesma entrega pode chegar mais de uma vez.
        if (!Cache::add("signdocsbrasil:webhook:{$event->id()}", true, now()->addDays(2))) {
            return;
        }

        Contrato::where('signdocs_session_id', $event->data()['sessionId'] ?? null)
            ->update([
                'assinado_em' => $event->data()['completedAt'] ?? now(),
                'signdocs_evidence_id' => $event->data()['evidenceId'] ?? null,
            ]);
    }
}
```

No Laravel 11+ o listener é descoberto automaticamente pelo tipo do parâmetro de `handle()`. No Laravel 10, registre-o no `EventServiceProvider`:

```php
protected $listen = [
    \SignDocsBrasil\Laravel\Events\SignDocsBrasilSigningSessionEvent::class => [
        \App\Listeners\MarcarContratoAssinado::class,
    ],
];
```

Lista completa de eventos e o conteúdo de `data`: [documentação de webhooks](https://docs.signdocs.com.br).

## Testes

```bash
composer install
vendor/bin/phpunit
```

Nos testes da sua aplicação, para interceptar as chamadas do SDK, registre um Guzzle próprio no container:

```php
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use SignDocsBrasil\Laravel\SignDocsBrasilFactory;

$this->app->instance(SignDocsBrasilFactory::GUZZLE_BINDING, new Client([
    'handler' => HandlerStack::create(new MockHandler([/* respostas */])),
    'base_uri' => 'https://api-hml.signdocs.com.br/',
    'http_errors' => false,
]));
```

O mesmo binding serve para proxy ou middlewares Guzzle em produção (`base_uri` e `http_errors => false` são obrigatórios). O SDK 2.4 usa esse Guzzle nas chamadas da API, mas não no pedido de token; nos testes, coloque um token no cache ou faça o mock com `signdocsbrasil:check`, que usa o Guzzle do binding também para o token.

## Licença

MIT. Veja [LICENSE](LICENSE).
