<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;
use SignDocsBrasil\Api\WebhookVerifier;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifies the HMAC-SHA256 signature of a SignDocs Brasil webhook delivery
 * with the SDK's WebhookVerifier: signing input "{X-SignDocs-Timestamp}.{raw body}",
 * hex digest in X-SignDocs-Signature, timestamp within the configured tolerance.
 * Anything else is rejected with 401 before the controller runs.
 */
final class VerifySignDocsBrasilWebhookSignature
{
    public const SIGNATURE_HEADER = 'X-SignDocs-Signature';
    public const TIMESTAMP_HEADER = 'X-SignDocs-Timestamp';

    public function __construct(
        private readonly ConfigRepository $config,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) $this->config->get('signdocsbrasil.webhooks.secret', '');
        if ($secret === '') {
            $this->logger->error('SignDocs Brasil webhook rejected: SIGNDOCSBRASIL_WEBHOOK_SECRET is not set.');

            return $this->reject();
        }

        $signature = (string) $request->headers->get(self::SIGNATURE_HEADER, '');
        $timestamp = (string) $request->headers->get(self::TIMESTAMP_HEADER, '');

        $valid = $signature !== '' && $timestamp !== '' && WebhookVerifier::verify(
            body: $request->getContent(),
            signatureHeader: strtolower($signature),
            timestampHeader: $timestamp,
            secret: $secret,
            toleranceSeconds: (int) $this->config->get('signdocsbrasil.webhooks.tolerance', 300),
        );

        if (!$valid) {
            $this->logger->warning('SignDocs Brasil webhook rejected: invalid or expired signature.', [
                'ip' => $request->ip(),
                'webhook_id' => $request->headers->get('X-SignDocs-Webhook-Id'),
            ]);

            return $this->reject();
        }

        return $next($request);
    }

    private function reject(): JsonResponse
    {
        return new JsonResponse(['message' => 'Invalid signature.'], 401);
    }
}
