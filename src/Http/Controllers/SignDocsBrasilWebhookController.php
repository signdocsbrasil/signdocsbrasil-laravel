<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\Http\Controllers;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use SignDocsBrasil\Laravel\Events\SignDocsBrasilApiEvent;
use SignDocsBrasil\Laravel\Events\SignDocsBrasilEnrollmentEvent;
use SignDocsBrasil\Laravel\Events\SignDocsBrasilEnvelopeEvent;
use SignDocsBrasil\Laravel\Events\SignDocsBrasilQuotaEvent;
use SignDocsBrasil\Laravel\Events\SignDocsBrasilSigningSessionEvent;
use SignDocsBrasil\Laravel\Events\SignDocsBrasilStepEvent;
use SignDocsBrasil\Laravel\Events\SignDocsBrasilTransactionEvent;
use SignDocsBrasil\Laravel\Events\SignDocsBrasilWebhookEvent;
use SignDocsBrasil\Laravel\Events\SignDocsBrasilWebhookReceived;

/**
 * Receives a verified webhook delivery, dispatches Laravel events and answers
 * 200 right away. Do slow work in queued listeners: SignDocs gives up on a
 * delivery after 15 seconds and retries on 5xx or timeout.
 */
final class SignDocsBrasilWebhookController
{
    /** @var array<string, class-string<SignDocsBrasilWebhookEvent>> */
    public const FAMILY_EVENTS = [
        'TRANSACTION' => SignDocsBrasilTransactionEvent::class,
        'SIGNING_SESSION' => SignDocsBrasilSigningSessionEvent::class,
        'ENVELOPE' => SignDocsBrasilEnvelopeEvent::class,
        'STEP' => SignDocsBrasilStepEvent::class,
        'ENROLLMENT' => SignDocsBrasilEnrollmentEvent::class,
        'QUOTA' => SignDocsBrasilQuotaEvent::class,
        'API' => SignDocsBrasilApiEvent::class,
    ];

    public function __invoke(Request $request, Dispatcher $events): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload) || !isset($payload['eventType']) || !is_string($payload['eventType'])) {
            // Signed but malformed: 400 is not retried by SignDocs.
            return new JsonResponse(['message' => 'Malformed payload.'], 400);
        }

        $webhookId = $request->headers->get('X-SignDocs-Webhook-Id');

        $events->dispatch(new SignDocsBrasilWebhookReceived($payload, $webhookId));

        $family = strstr($payload['eventType'], '.', true);
        if ($family !== false && isset(self::FAMILY_EVENTS[$family])) {
            $class = self::FAMILY_EVENTS[$family];
            $events->dispatch(new $class($payload, $webhookId));
        }

        return new JsonResponse(['received' => true]);
    }
}
