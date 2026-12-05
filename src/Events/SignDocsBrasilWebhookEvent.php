<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\Events;

use SignDocsBrasil\Api\WebhookEventType;

/**
 * Base class of every webhook event. The payload is the verified JSON body:
 *
 *     {"id": "...", "eventType": "SIGNING_SESSION.COMPLETED", "tenantId": "...",
 *      "transactionId": "...", "timestamp": "2026-12-04T12:00:00.000Z", "data": {...}}
 *
 * `id` is stable across delivery retries and manual re-sends: use it to make
 * listeners idempotent. The event holds only scalars and arrays, so it is
 * safe to hand to queued listeners.
 */
abstract class SignDocsBrasilWebhookEvent
{
    /**
     * @param array<string, mixed> $payload   Decoded JSON body
     * @param string|null          $webhookId Value of the X-SignDocs-Webhook-Id header
     */
    final public function __construct(
        public readonly array $payload,
        public readonly ?string $webhookId = null,
    ) {
    }

    /** Delivery ID, stable across retries. */
    public function id(): ?string
    {
        return isset($this->payload['id']) ? (string) $this->payload['id'] : null;
    }

    /** Raw event type string, e.g. "SIGNING_SESSION.COMPLETED". */
    public function eventTypeName(): string
    {
        return (string) ($this->payload['eventType'] ?? '');
    }

    /** Event type as the SDK enum, or null for a type this SDK version does not know. */
    public function eventType(): ?WebhookEventType
    {
        return WebhookEventType::tryFrom($this->eventTypeName());
    }

    public function is(WebhookEventType|string $type): bool
    {
        return $this->eventTypeName() === ($type instanceof WebhookEventType ? $type->value : $type);
    }

    public function tenantId(): ?string
    {
        return isset($this->payload['tenantId']) ? (string) $this->payload['tenantId'] : null;
    }

    public function transactionId(): ?string
    {
        return isset($this->payload['transactionId']) ? (string) $this->payload['transactionId'] : null;
    }

    public function timestamp(): ?string
    {
        return isset($this->payload['timestamp']) ? (string) $this->payload['timestamp'] : null;
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return is_array($this->payload['data'] ?? null) ? $this->payload['data'] : [];
    }
}
