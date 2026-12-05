<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\Console;

use Illuminate\Console\Command;
use SignDocsBrasil\Api\Errors\SignDocsBrasilException;
use SignDocsBrasil\Api\SignDocsBrasilClient;

final class WebhookListCommand extends Command
{
    protected $signature = 'signdocsbrasil:webhook:list';

    protected $description = 'Lista os webhooks registrados na SignDocs Brasil';

    public function handle(SignDocsBrasilClient $client): int
    {
        try {
            $webhooks = $client->webhooks->list();
        } catch (SignDocsBrasilException $e) {
            $this->error('Falha ao listar webhooks: ' . $e->getMessage());

            return self::FAILURE;
        }

        if ($webhooks === []) {
            $this->info('Nenhum webhook registrado.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'URL', 'Status', 'Eventos', 'Criado em'],
            array_map(static fn ($w) => [
                $w->webhookId,
                $w->url,
                $w->status,
                implode("\n", $w->events),
                $w->createdAt,
            ], $webhooks),
        );

        return self::SUCCESS;
    }
}
