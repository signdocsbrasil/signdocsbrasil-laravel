<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel;

use SignDocsBrasil\Api\Resources\DocumentGroupsResource;
use SignDocsBrasil\Api\Resources\DocumentsResource;
use SignDocsBrasil\Api\Resources\EnvelopesResource;
use SignDocsBrasil\Api\Resources\EvidenceResource;
use SignDocsBrasil\Api\Resources\HealthResource;
use SignDocsBrasil\Api\Resources\SigningResource;
use SignDocsBrasil\Api\Resources\SigningSessionsResource;
use SignDocsBrasil\Api\Resources\StepsResource;
use SignDocsBrasil\Api\Resources\TransactionsResource;
use SignDocsBrasil\Api\Resources\UsersResource;
use SignDocsBrasil\Api\Resources\VerificationResource;
use SignDocsBrasil\Api\Resources\WebhooksResource;
use SignDocsBrasil\Api\SignDocsBrasilClient;

/**
 * Root of the SignDocsBrasil facade. The SDK exposes its resources as
 * properties, which a facade cannot proxy; this class exposes them as methods
 * (SignDocsBrasil::signingSessions()->create(...)). The client is resolved
 * lazily, so the application boots without credentials.
 */
final class SignDocsBrasilManager
{
    /** @param \Closure(): SignDocsBrasilClient $resolver */
    public function __construct(private readonly \Closure $resolver)
    {
    }

    public function client(): SignDocsBrasilClient
    {
        return ($this->resolver)();
    }

    public function health(): HealthResource
    {
        return $this->client()->health;
    }

    public function transactions(): TransactionsResource
    {
        return $this->client()->transactions;
    }

    public function documents(): DocumentsResource
    {
        return $this->client()->documents;
    }

    public function steps(): StepsResource
    {
        return $this->client()->steps;
    }

    public function signing(): SigningResource
    {
        return $this->client()->signing;
    }

    public function evidence(): EvidenceResource
    {
        return $this->client()->evidence;
    }

    public function verification(): VerificationResource
    {
        return $this->client()->verification;
    }

    public function users(): UsersResource
    {
        return $this->client()->users;
    }

    public function webhooks(): WebhooksResource
    {
        return $this->client()->webhooks;
    }

    public function documentGroups(): DocumentGroupsResource
    {
        return $this->client()->documentGroups;
    }

    public function signingSessions(): SigningSessionsResource
    {
        return $this->client()->signingSessions;
    }

    public function envelopes(): EnvelopesResource
    {
        return $this->client()->envelopes;
    }
}
