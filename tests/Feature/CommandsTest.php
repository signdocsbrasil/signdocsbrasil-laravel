<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\Tests\Feature;

use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Artisan;
use SignDocsBrasil\Laravel\Tests\TestCase;

final class CommandsTest extends TestCase
{
    public function test_check_reports_environment_and_granted_scopes_without_secrets(): void
    {
        $jwt = self::fakeJwt([
            'sub' => self::CLIENT_ID,
            'tenantId' => 't_test',
            'credentialMode' => 'SANDBOX',
            'scopes' => ['transactions:read', 'webhooks:write'],
            'exp' => time() + 900,
        ]);
        $this->fakeHttp(self::jsonResponse(['access_token' => $jwt, 'token_type' => 'Bearer', 'expires_in' => 900, 'scope' => 'transactions:read webhooks:write']));

        $exit = Artisan::call('signdocsbrasil:check');
        $out = Artisan::output();

        self::assertSame(0, $exit, $out);
        self::assertStringContainsString('hml', $out);
        self::assertStringContainsString('https://api-hml.signdocs.com.br', $out);
        self::assertStringContainsString('transactions:read webhooks:write', $out);
        self::assertStringContainsString('t_test', $out);
        self::assertStringContainsString('SANDBOX', $out);
        self::assertStringNotContainsString(self::CLIENT_SECRET, $out);
        self::assertStringNotContainsString(self::CLIENT_ID, $out);
        self::assertStringNotContainsString($jwt, $out);

        $request = $this->history[0]['request'];
        self::assertSame('https://api-hml.signdocs.com.br/oauth2/token', (string) $request->getUri());
        parse_str((string) $request->getBody(), $form);
        self::assertSame('client_credentials', $form['grant_type']);
    }

    public function test_check_always_requests_a_fresh_token(): void
    {
        $this->seedToken('stale-cached');
        $this->fakeHttp(self::jsonResponse(['access_token' => self::fakeJwt(['scopes' => []]), 'expires_in' => 900]));

        self::assertSame(0, Artisan::call('signdocsbrasil:check'));
        self::assertCount(1, $this->history);
    }

    public function test_check_fails_on_rejected_credentials(): void
    {
        $this->fakeHttp(self::jsonResponse(['error' => 'invalid_client'], 401));

        $exit = Artisan::call('signdocsbrasil:check');
        $out = Artisan::output();

        self::assertSame(1, $exit);
        self::assertStringContainsString('Falha ao obter token', $out);
        self::assertStringNotContainsString(self::CLIENT_SECRET, $out);
    }

    public function test_check_fails_on_missing_config(): void
    {
        config(['signdocsbrasil.client_secret' => null]);
        $this->app->forgetInstance(\SignDocsBrasil\Laravel\SignDocsBrasilFactory::class);

        self::assertSame(1, Artisan::call('signdocsbrasil:check'));
        self::assertStringContainsString('SIGNDOCSBRASIL_CLIENT_SECRET', Artisan::output());
    }

    public function test_webhook_list(): void
    {
        $this->seedToken();
        $this->fakeHttp(self::jsonResponse(['webhooks' => [[
            'webhookId' => 'wh_123', 'url' => 'https://app.example.com/hook', 'status' => 'ACTIVE',
            'events' => ['TRANSACTION.COMPLETED'], 'createdAt' => '2026-12-01T00:00:00Z',
        ]]]));

        self::assertSame(0, Artisan::call('signdocsbrasil:webhook:list'));
        $out = Artisan::output();
        self::assertStringContainsString('wh_123', $out);
        self::assertStringContainsString('https://app.example.com/hook', $out);
        self::assertStringContainsString('TRANSACTION.COMPLETED', $out);
        self::assertSame('/v1/webhooks', $this->history[0]['request']->getUri()->getPath());
    }

    public function test_webhook_list_empty(): void
    {
        $this->seedToken();
        $this->fakeHttp(self::jsonResponse(['webhooks' => []]));

        self::assertSame(0, Artisan::call('signdocsbrasil:webhook:list'));
        self::assertStringContainsString('Nenhum webhook', Artisan::output());
    }

    public function test_webhook_register_sends_events_and_shows_secret_once(): void
    {
        $this->seedToken();
        $this->fakeHttp(self::jsonResponse([
            'webhookId' => 'wh_new', 'url' => 'https://app.example.com/hook', 'secret' => 'whsec_shown_once',
            'events' => ['TRANSACTION.COMPLETED', 'ENVELOPE.ALL_SIGNED'], 'status' => 'ACTIVE', 'createdAt' => '2026-12-04T00:00:00Z',
        ], 201));

        $exit = Artisan::call('signdocsbrasil:webhook:register', [
            'url' => 'https://app.example.com/hook',
            '--events' => ['transaction.completed', 'ENVELOPE.ALL_SIGNED'],
        ]);

        $out = Artisan::output();
        self::assertSame(0, $exit, $out);
        self::assertStringContainsString('SIGNDOCSBRASIL_WEBHOOK_SECRET=whsec_shown_once', $out);

        $body = json_decode((string) $this->history[0]['request']->getBody(), true);
        self::assertSame('https://app.example.com/hook', $body['url']);
        self::assertSame(['TRANSACTION.COMPLETED', 'ENVELOPE.ALL_SIGNED'], $body['events']);
    }

    public function test_webhook_register_defaults_to_all_non_nt65_events(): void
    {
        $this->seedToken();
        $this->fakeHttp(self::jsonResponse(['webhookId' => 'wh', 'secret' => 's', 'events' => []], 201));

        self::assertSame(0, Artisan::call('signdocsbrasil:webhook:register', ['url' => 'https://app.example.com/hook']));

        $events = json_decode((string) $this->history[0]['request']->getBody(), true)['events'];
        self::assertCount(18, $events);
        self::assertContains('SIGNING_SESSION.COMPLETED', $events);
        self::assertNotContains('TRANSACTION.DEADLINE_APPROACHING', $events);
        self::assertNotContains('STEP.PURPOSE_DISCLOSURE_SENT', $events);
    }

    public function test_webhook_register_rejects_unknown_event_and_http_url(): void
    {
        $this->fakeHttp();

        self::assertSame(1, Artisan::call('signdocsbrasil:webhook:register', ['url' => 'https://a.example.com', '--events' => ['NOPE.X']]));
        self::assertStringContainsString('Evento desconhecido', Artisan::output());

        self::assertSame(1, Artisan::call('signdocsbrasil:webhook:register', ['url' => 'http://a.example.com']));
        self::assertCount(0, $this->history);
    }

    public function test_webhook_register_reports_api_error(): void
    {
        $this->seedToken();
        $this->fakeHttp(new Response(400, ['Content-Type' => 'application/problem+json'], json_encode([
            'type' => 'about:blank', 'title' => 'Bad Request', 'status' => 400, 'detail' => 'URL inválida',
        ])));

        self::assertSame(1, Artisan::call('signdocsbrasil:webhook:register', ['url' => 'https://a.example.com/x']));
        self::assertStringContainsString('Falha ao registrar webhook', Artisan::output());
    }
}
