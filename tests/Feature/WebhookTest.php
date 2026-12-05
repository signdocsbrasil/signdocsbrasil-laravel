<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use SignDocsBrasil\Api\WebhookEventType;
use SignDocsBrasil\Laravel\Events\SignDocsBrasilEnvelopeEvent;
use SignDocsBrasil\Laravel\Events\SignDocsBrasilSigningSessionEvent;
use SignDocsBrasil\Laravel\Events\SignDocsBrasilTransactionEvent;
use SignDocsBrasil\Laravel\Events\SignDocsBrasilWebhookReceived;
use SignDocsBrasil\Laravel\Tests\TestCase;

final class WebhookTest extends TestCase
{
    private const EVENTS = [
        SignDocsBrasilWebhookReceived::class,
        SignDocsBrasilTransactionEvent::class,
        SignDocsBrasilSigningSessionEvent::class,
        SignDocsBrasilEnvelopeEvent::class,
    ];

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('signdocsbrasil.webhooks.enabled', true);
    }

    protected function customPath($app): void
    {
        $app['config']->set('signdocsbrasil.webhooks.path', '/hooks/sdb/');
    }

    public function test_valid_delivery_dispatches_generic_and_typed_events(): void
    {
        Event::fake(self::EVENTS);

        $body = self::payload('SIGNING_SESSION.COMPLETED', ['sessionId' => 'ss_1', 'status' => 'COMPLETED']);
        $this->deliver($body)->assertOk()->assertExactJson(['received' => true]);

        Event::assertDispatched(SignDocsBrasilWebhookReceived::class, function (SignDocsBrasilWebhookReceived $e) {
            return $e->id() === 'evt_1'
                && $e->is(WebhookEventType::SigningSessionCompleted)
                && $e->eventType() === WebhookEventType::SigningSessionCompleted
                && $e->transactionId() === 'tx_1'
                && $e->tenantId() === 't_1'
                && $e->data()['sessionId'] === 'ss_1'
                && $e->webhookId === 'wh_1';
        });
        Event::assertDispatched(SignDocsBrasilSigningSessionEvent::class, fn ($e) => $e->is('SIGNING_SESSION.COMPLETED'));
        Event::assertNotDispatched(SignDocsBrasilTransactionEvent::class);
    }

    public function test_each_family_maps_to_its_event(): void
    {
        Event::fake(self::EVENTS);

        $this->deliver(self::payload('TRANSACTION.COMPLETED'))->assertOk();
        $this->deliver(self::payload('ENVELOPE.ALL_SIGNED'))->assertOk();

        Event::assertDispatchedTimes(SignDocsBrasilWebhookReceived::class, 2);
        Event::assertDispatched(SignDocsBrasilTransactionEvent::class, fn ($e) => $e->is('TRANSACTION.COMPLETED'));
        Event::assertDispatched(SignDocsBrasilEnvelopeEvent::class, fn ($e) => $e->is('ENVELOPE.ALL_SIGNED'));
    }

    public function test_unknown_event_type_still_dispatches_generic_event(): void
    {
        Event::fake(self::EVENTS);

        $this->deliver(self::payload('SOMETHING_NEW.HAPPENED'))->assertOk();

        Event::assertDispatched(SignDocsBrasilWebhookReceived::class, fn ($e) => $e->eventType() === null);
        Event::assertDispatchedTimes(SignDocsBrasilWebhookReceived::class, 1);
    }

    public function test_bad_signature_is_rejected(): void
    {
        Event::fake(self::EVENTS);
        $body = self::payload('TRANSACTION.COMPLETED');
        $ts = (string) time();

        $this->call('POST', '/signdocsbrasil/webhook', [], [], [], self::server(hash_hmac('sha256', "{$ts}.{$body}", 'wrong-secret'), $ts), $body)
            ->assertStatus(401);

        // Body tampered after signing.
        $this->call('POST', '/signdocsbrasil/webhook', [], [], [], self::server(self::sign($body, $ts), $ts), $body . ' ')
            ->assertStatus(401);

        Event::assertNotDispatched(SignDocsBrasilWebhookReceived::class);
    }

    public function test_stale_timestamp_is_rejected(): void
    {
        Event::fake(self::EVENTS);
        $body = self::payload('TRANSACTION.COMPLETED');
        $ts = (string) (time() - 301);

        $this->call('POST', '/signdocsbrasil/webhook', [], [], [], self::server(self::sign($body, $ts), $ts), $body)
            ->assertStatus(401);

        Event::assertNotDispatched(SignDocsBrasilWebhookReceived::class);
    }

    public function test_future_timestamp_beyond_tolerance_is_rejected(): void
    {
        $body = self::payload('TRANSACTION.COMPLETED');
        $ts = (string) (time() + 400);

        $this->call('POST', '/signdocsbrasil/webhook', [], [], [], self::server(self::sign($body, $ts), $ts), $body)
            ->assertStatus(401);
    }

    public function test_missing_headers_are_rejected(): void
    {
        $this->call('POST', '/signdocsbrasil/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], self::payload('TRANSACTION.COMPLETED'))
            ->assertStatus(401);
    }

    public function test_missing_secret_rejects_everything(): void
    {
        config(['signdocsbrasil.webhooks.secret' => null]);

        $this->deliver(self::payload('TRANSACTION.COMPLETED'))->assertStatus(401);
    }

    public function test_signed_but_malformed_payload_is_400(): void
    {
        Event::fake(self::EVENTS);

        $this->deliver('not json')->assertStatus(400);
        $this->deliver('{"no":"eventType"}')->assertStatus(400);

        Event::assertNotDispatched(SignDocsBrasilWebhookReceived::class);
    }

    public function test_route_is_named_and_not_in_web_group(): void
    {
        $route = Route::getRoutes()->getByName('signdocsbrasil.webhook');

        self::assertNotNull($route);
        self::assertSame('signdocsbrasil/webhook', $route->uri());
        self::assertNotContains('web', $route->gatherMiddleware());
    }

    #[DefineEnvironment('customPath')]
    public function test_custom_path(): void
    {
        Event::fake(self::EVENTS);

        $this->deliver(self::payload('TRANSACTION.CREATED'), '/hooks/sdb')->assertOk();
        Event::assertDispatched(SignDocsBrasilTransactionEvent::class);
    }

    private function deliver(string $body, string $uri = '/signdocsbrasil/webhook'): \Illuminate\Testing\TestResponse
    {
        $ts = (string) time();

        return $this->call('POST', $uri, [], [], [], self::server(self::sign($body, $ts), $ts), $body);
    }

    private static function sign(string $body, string $ts): string
    {
        return hash_hmac('sha256', "{$ts}.{$body}", self::WEBHOOK_SECRET);
    }

    /** @return array<string, string> */
    private static function server(string $signature, string $timestamp): array
    {
        return [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNDOCS_SIGNATURE' => $signature,
            'HTTP_X_SIGNDOCS_TIMESTAMP' => $timestamp,
            'HTTP_X_SIGNDOCS_WEBHOOK_ID' => 'wh_1',
        ];
    }

    /** @param array<string, mixed> $data */
    private static function payload(string $type, array $data = []): string
    {
        return json_encode([
            'id' => 'evt_1',
            'eventType' => $type,
            'tenantId' => 't_1',
            'transactionId' => 'tx_1',
            'timestamp' => '2026-12-04T12:00:00.000Z',
            'data' => $data,
        ], JSON_THROW_ON_ERROR);
    }
}
