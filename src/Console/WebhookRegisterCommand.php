<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\Console;

use Illuminate\Console\Command;
use SignDocsBrasil\Api\Errors\SignDocsBrasilException;
use SignDocsBrasil\Api\Models\RegisterWebhookRequest;
use SignDocsBrasil\Api\SignDocsBrasilClient;
use SignDocsBrasil\Api\WebhookEventType;

final class WebhookRegisterCommand extends Command
{
    protected $signature = 'signdocsbrasil:webhook:register
        {url : URL pública HTTPS que receberá os eventos (ex.: https://app.exemplo.com.br/signdocsbrasil/webhook)}
        {--events=* : Eventos a assinar (repita a opção). Padrão: todos, exceto os exclusivos da NT65}';

    protected $description = 'Registra um webhook na SignDocs Brasil e mostra o segredo de assinatura (exibido uma única vez)';

    public function handle(SignDocsBrasilClient $client): int
    {
        $url = (string) $this->argument('url');
        if (filter_var($url, FILTER_VALIDATE_URL) === false || !str_starts_with(strtolower($url), 'https://')) {
            $this->error('A URL precisa ser absoluta e HTTPS.');

            return self::FAILURE;
        }

        $events = $this->events();
        if ($events === null) {
            return self::FAILURE;
        }

        try {
            $webhook = $client->webhooks->register(new RegisterWebhookRequest(url: $url, events: $events));
        } catch (SignDocsBrasilException $e) {
            $this->error('Falha ao registrar webhook: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info("Webhook registrado: {$webhook->webhookId}");
        $this->line('Eventos: ' . implode(', ', $webhook->events));
        $this->newLine();
        $this->warn('Guarde o segredo abaixo agora: a API não o mostra de novo. Não o coloque em logs nem no git.');
        $this->line("SIGNDOCSBRASIL_WEBHOOK_SECRET={$webhook->secret}");

        return self::SUCCESS;
    }

    /** @return string[]|null */
    private function events(): ?array
    {
        $given = array_values(array_filter(array_map(
            'trim',
            // Accept both --events=A --events=B and --events=A,B
            explode(',', implode(',', (array) $this->option('events'))),
        )));

        if ($given === []) {
            return array_values(array_map(
                static fn (WebhookEventType $t) => $t->value,
                array_filter(WebhookEventType::cases(), static fn (WebhookEventType $t) => !$t->isNt65()),
            ));
        }

        $events = [];
        foreach ($given as $name) {
            $type = WebhookEventType::tryFrom(strtoupper($name));
            if ($type === null) {
                $this->error("Evento desconhecido: {$name}");
                $this->line('Válidos: ' . implode(', ', array_map(static fn ($t) => $t->value, WebhookEventType::cases())));

                return null;
            }
            $events[] = $type->value;
        }

        return array_values(array_unique($events));
    }
}
