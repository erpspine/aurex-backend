<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Client for the NextSMS gateway (messaging-service.co.tz).
 *
 * Endpoints used:
 *  POST /api/sms/v1/text/single  one text to one or many numbers ("to" may be an array)
 *  POST /api/sms/v1/text/multi   different texts to different numbers
 *  GET  /api/sms/v1/balance      remaining SMS credit
 *  GET  /api/sms/v1/reports      delivery reports
 * In test mode the send endpoints switch to /api/sms/v1/test/text/...: nothing is delivered or billed.
 */
class BulkSmsService
{
    /**
     * Send one text to a single number. Throws on gateway failure.
     *
     * @return array<string, mixed>
     */
    public function sendTextSingle(string $to, string $text, ?string $senderId = null): array
    {
        $phone = $this->normalizePhone($to);

        if ($phone === '') {
            throw new RuntimeException('Phone number is not valid.');
        }

        return $this->parseResponse(
            $this->client()->post($this->sendPath('single'), [
                'from' => $this->senderId($senderId),
                'to' => $phone,
                'text' => $text,
            ])
        );
    }

    /**
     * Send the same text to many numbers. Numbers are normalised, de-duplicated
     * and sent in batches; a failed batch is recorded and the rest still go out.
     *
     * @param  array<int, string>  $recipients
     * @return array{
     *     requested: int, valid: int, sent: int, failed: int,
     *     invalid: array<int, string>, batches: array<int, array<string, mixed>>
     * }
     */
    public function sendBulk(array $recipients, string $text, ?string $senderId = null): array
    {
        [$valid, $invalid] = $this->partitionPhones($recipients);
        $from = $this->senderId($senderId);

        $summary = [
            'requested' => count($recipients),
            'valid' => count($valid),
            'sent' => 0,
            'failed' => 0,
            'invalid' => $invalid,
            'batches' => [],
        ];

        foreach (array_chunk($valid, $this->chunkSize()) as $index => $chunk) {
            try {
                $response = $this->parseResponse(
                    $this->client()->post($this->sendPath('single'), [
                        'from' => $from,
                        'to' => $chunk,
                        'text' => $text,
                    ])
                );

                $summary['sent'] += count($chunk);
                $summary['batches'][] = ['batch' => $index + 1, 'count' => count($chunk), 'status' => 'sent', 'response' => $response];
            } catch (Throwable $e) {
                Log::warning('Bulk SMS batch failed', ['batch' => $index + 1, 'error' => $e->getMessage()]);

                $summary['failed'] += count($chunk);
                $summary['batches'][] = ['batch' => $index + 1, 'count' => count($chunk), 'status' => 'failed', 'recipients' => $chunk, 'error' => $e->getMessage()];
            }
        }

        return $summary;
    }

    /**
     * Send a different text to each number (personalised messages).
     *
     * @param  array<int, array{to: string, text: string}>  $messages
     * @return array{
     *     requested: int, valid: int, sent: int, failed: int,
     *     invalid: array<int, string>, batches: array<int, array<string, mixed>>
     * }
     */
    public function sendMulti(array $messages, ?string $senderId = null): array
    {
        $from = $this->senderId($senderId);
        $payload = [];
        $invalid = [];

        foreach ($messages as $message) {
            $phone = $this->normalizePhone((string) ($message['to'] ?? ''));
            $text = trim((string) ($message['text'] ?? ''));

            if ($phone === '' || $text === '') {
                $invalid[] = (string) ($message['to'] ?? '');

                continue;
            }

            $payload[] = ['from' => $from, 'to' => $phone, 'text' => $text];
        }

        $summary = [
            'requested' => count($messages),
            'valid' => count($payload),
            'sent' => 0,
            'failed' => 0,
            'invalid' => $invalid,
            'batches' => [],
        ];

        foreach (array_chunk($payload, $this->chunkSize()) as $index => $chunk) {
            try {
                $response = $this->parseResponse(
                    $this->client()->post($this->sendPath('multi'), ['messages' => $chunk])
                );

                $summary['sent'] += count($chunk);
                $summary['batches'][] = ['batch' => $index + 1, 'count' => count($chunk), 'status' => 'sent', 'response' => $response];
            } catch (Throwable $e) {
                Log::warning('Bulk SMS multi batch failed', ['batch' => $index + 1, 'error' => $e->getMessage()]);

                $summary['failed'] += count($chunk);
                $summary['batches'][] = ['batch' => $index + 1, 'count' => count($chunk), 'status' => 'failed', 'recipients' => array_column($chunk, 'to'), 'error' => $e->getMessage()];
            }
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>  e.g. ['sms_balance' => 1200]
     */
    public function getBalance(): array
    {
        return $this->parseResponse($this->client()->retry(2, 500, throw: false)->get('/api/sms/v1/balance'));
    }

    /**
     * Delivery reports, either for one message id or for a date range (Y-m-d).
     *
     * @return array<string, mixed>
     */
    public function getDeliveryReports(?string $messageId = null, ?string $sentSince = null, ?string $sentUntil = null): array
    {
        $query = array_filter([
            'messageId' => $messageId,
            'sentSince' => $sentSince,
            'sentUntil' => $sentUntil,
        ], static fn ($value) => $value !== null && $value !== '');

        return $this->parseResponse($this->client()->retry(2, 500, throw: false)->get('/api/sms/v1/reports', $query));
    }

    /**
     * Convert a phone number to the 255XXXXXXXXX form the gateway expects.
     * Returns '' when the number cannot be valid.
     */
    public function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        // Local Tanzanian formats: 0712345678 or 712345678.
        if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
            $digits = '255'.substr($digits, 1);
        } elseif (strlen($digits) === 9 && preg_match('/^[67]/', $digits)) {
            $digits = '255'.$digits;
        }

        // E.164 allows 8–15 digits including the country code.
        return preg_match('/^[1-9]\d{7,14}$/', $digits) ? $digits : '';
    }

    /**
     * @param  array<int, string>  $phones
     * @return array{0: array<int, string>, 1: array<int, string>}  [valid unique, invalid originals]
     */
    private function partitionPhones(array $phones): array
    {
        $valid = [];
        $invalid = [];

        foreach ($phones as $phone) {
            $normalized = $this->normalizePhone((string) $phone);

            if ($normalized === '') {
                $invalid[] = (string) $phone;
            } else {
                $valid[$normalized] = $normalized;
            }
        }

        return [array_values($valid), $invalid];
    }

    private function client(): PendingRequest
    {
        $username = (string) config('services.bulk_sms.username');
        $password = (string) config('services.bulk_sms.password');

        if ($username === '' || $password === '') {
            throw new RuntimeException('Bulk SMS credentials are not configured.');
        }

        return Http::baseUrl((string) config('services.bulk_sms.base_url'))
            ->withBasicAuth($username, $password)
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('services.bulk_sms.timeout', 15));
    }

    private function sendPath(string $kind): string
    {
        return config('services.bulk_sms.test_mode')
            ? "/api/sms/v1/test/text/{$kind}"
            : "/api/sms/v1/text/{$kind}";
    }

    private function senderId(?string $senderId): string
    {
        return $senderId ?: (string) config('services.bulk_sms.sender_id', 'AUREX');
    }

    private function chunkSize(): int
    {
        return max(1, (int) config('services.bulk_sms.chunk_size', 100));
    }

    /**
     * @return array<string, mixed>
     */
    private function parseResponse(Response $response): array
    {
        if ($response->successful()) {
            $json = $response->json();

            return is_array($json) ? $json : ['raw' => $response->body()];
        }

        $payload = $response->json();
        $errorText = is_array($payload)
            ? ($payload['message'] ?? $payload['error'] ?? json_encode($payload))
            : $response->body();

        throw new RuntimeException(
            sprintf('Bulk SMS request failed (%d): %s', $response->status(), $errorText)
        );
    }
}
