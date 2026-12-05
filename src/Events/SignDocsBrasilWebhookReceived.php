<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\Events;

/**
 * Dispatched for every verified webhook delivery, whatever its event type.
 */
final class SignDocsBrasilWebhookReceived extends SignDocsBrasilWebhookEvent
{
}
