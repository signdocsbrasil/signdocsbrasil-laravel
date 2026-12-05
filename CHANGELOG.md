# Changelog

Todas as mudanças relevantes deste pacote são documentadas aqui.
O formato segue [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) e o projeto usa [SemVer](https://semver.org/lang/pt-BR/).

## [Unreleased]

## [0.1.0] - 2026-12-05

### Adicionado
- `SignDocsBrasilServiceProvider` com auto-discovery: registra o `SignDocsBrasilClient` do SDK PHP oficial (`signdocs-brasil/signdocs-brasil-php` ^2.4.1) como singleton, a partir de `config/signdocsbrasil.php`.
- Autenticação por `client_secret` ou `private_key_jwt` (ES256, `SIGNDOCSBRASIL_PRIVATE_KEY_PATH` ou `SIGNDOCSBRASIL_PRIVATE_KEY` + `SIGNDOCSBRASIL_KID`).
- Ambientes `hml` (padrão) e `prod` via `SIGNDOCSBRASIL_ENVIRONMENT`.
- Cache do token OAuth2 no cache do Laravel (`LaravelTokenCache`), compartilhado entre requisições e workers de fila; a chave nunca contém o segredo.
- Facade `SignDocsBrasil` (`SignDocsBrasil::signingSessions()`, `::envelopes()`, `::documents()`, ...).
- Rota opcional de webhook (`webhooks.enabled`, padrão `POST /signdocsbrasil/webhook`) com middleware de verificação HMAC-SHA256 (`X-SignDocs-Signature` + `X-SignDocs-Timestamp`, tolerância de 300 s) usando o `WebhookVerifier` do SDK; responde 401 a assinatura inválida ou expirada.
- Eventos `SignDocsBrasilWebhookReceived` (todo evento) e um evento por família: `SignDocsBrasilTransactionEvent`, `SignDocsBrasilSigningSessionEvent`, `SignDocsBrasilEnvelopeEvent`, `SignDocsBrasilStepEvent`, `SignDocsBrasilEnrollmentEvent`, `SignDocsBrasilQuotaEvent`, `SignDocsBrasilApiEvent`.
- Comandos `signdocsbrasil:check`, `signdocsbrasil:webhook:register` e `signdocsbrasil:webhook:list`.
