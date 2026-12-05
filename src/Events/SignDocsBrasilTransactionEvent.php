<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\Events;

/**
 * TRANSACTION.* events (CREATED, COMPLETED, CANCELLED, FAILED, EXPIRED, FALLBACK, DEADLINE_APPROACHING).
 */
final class SignDocsBrasilTransactionEvent extends SignDocsBrasilWebhookEvent
{
}
