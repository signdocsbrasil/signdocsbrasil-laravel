<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \SignDocsBrasil\Api\SignDocsBrasilClient client()
 * @method static \SignDocsBrasil\Api\Resources\HealthResource health()
 * @method static \SignDocsBrasil\Api\Resources\TransactionsResource transactions()
 * @method static \SignDocsBrasil\Api\Resources\DocumentsResource documents()
 * @method static \SignDocsBrasil\Api\Resources\StepsResource steps()
 * @method static \SignDocsBrasil\Api\Resources\SigningResource signing()
 * @method static \SignDocsBrasil\Api\Resources\EvidenceResource evidence()
 * @method static \SignDocsBrasil\Api\Resources\VerificationResource verification()
 * @method static \SignDocsBrasil\Api\Resources\UsersResource users()
 * @method static \SignDocsBrasil\Api\Resources\WebhooksResource webhooks()
 * @method static \SignDocsBrasil\Api\Resources\DocumentGroupsResource documentGroups()
 * @method static \SignDocsBrasil\Api\Resources\SigningSessionsResource signingSessions()
 * @method static \SignDocsBrasil\Api\Resources\EnvelopesResource envelopes()
 *
 * @see \SignDocsBrasil\Laravel\SignDocsBrasilManager
 */
final class SignDocsBrasil extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'signdocsbrasil';
    }
}
