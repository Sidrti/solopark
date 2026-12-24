<?php

namespace App\Services;

use GuzzleHttp\Client;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SendinBlue\Client\Api\TransactionalEmailsApi;
use SendinBlue\Client\Configuration;
use SendinBlue\Client\Model\SendSmtpEmail;

class BrevoService
{
    protected $apiInstance;

    public function __construct()
    {
        $config = Configuration::getDefaultConfiguration()->setApiKey('api-key', config('services.brevo.key'));
        $this->apiInstance = new TransactionalEmailsApi(
            new Client(['connect_timeout' => 5, 'timeout' => 10]),
            $config
        );
    }

    public function sendSms(string $recipient, string $message, string $callback): ?string
    {
        $localIndiaTest = app()->environment('local') && str_starts_with($recipient, '91');
        $sender = $localIndiaTest ? config('services.brevo.local_sms_sender') : null;
        $payload = [
            'sender' => $sender ?: config('services.brevo.sms_sender'),
            'recipient' => $recipient,
            'content' => $message,
            'type' => 'transactional',
        ];

        if (! $localIndiaTest || ! in_array(parse_url($callback, PHP_URL_HOST), ['localhost', '127.0.0.1', '[::1]'], true)) {
            $payload['webUrl'] = $callback;
        }

        try {
            $response = Http::withHeaders(['api-key' => config('services.brevo.key')])
                ->acceptJson()->connectTimeout(5)->timeout(10)
                ->post('https://api.brevo.com/v3/transactionalSMS/send', $payload);

            $messageId = $response->json('messageId');
            if ($response->successful() && $messageId) {
                return (string) $messageId;
            }

            Log::warning('Brevo rejected a host confirmation SMS.', ['status' => $response->status()]);
        } catch (ConnectionException) {
            Log::warning('Brevo could not be reached for a host confirmation SMS.');
        }

        return null;
    }

    public function smsDeliveryFailed(string $recipient, string $messageId): bool
    {
        try {
            $response = Http::withHeaders(['api-key' => config('services.brevo.key')])
                ->acceptJson()->connectTimeout(5)->timeout(10)
                ->get('https://api.brevo.com/v3/transactionalSMS/statistics/events', [
                    'phoneNumber' => $recipient,
                    'days' => 1,
                    'limit' => 100,
                ]);

            if (! $response->successful()) {
                Log::warning('Brevo could not report host SMS delivery.', ['status' => $response->status()]);

                return false;
            }

            foreach ($response->json('events', []) as $event) {
                if ((string) ($event['messageId'] ?? '') === $messageId && self::isSmsFailureStatus($event['event'] ?? null)) {
                    return true;
                }
            }
        } catch (ConnectionException) {
            Log::warning('Brevo could not be reached for host SMS delivery status.');
        }

        return false;
    }

    public static function isSmsFailureStatus(mixed $status): bool
    {
        return is_string($status) && in_array(strtolower(preg_replace('/[^a-z]/i', '', $status)), [
            'softbounce', 'softbounces', 'hardbounce', 'hardbounces', 'skip', 'skipped', 'bl', 'blocked',
            'rej', 'rejected', 'blacklisted', 'unsubscribe', 'unsubscribed', 'failed', 'undelivered',
        ], true);
    }

    public function sendEmail($to, $subject, $message, $params = [])
    {
        // if (app()->environment('local')) {
        //     return true;
        // }

        $data = [
            'subject' => $subject,
            'sender' => ['name' => 'Solo Park', 'email' => 'dodap2020@gmail.com'],
            'replyTo' => ['name' => 'Solo Park', 'email' => config('parking.requests_email')],
            'to' => [['email' => $to]],
            'htmlContent' => $message,
        ];

        if (!empty($params)) {
            $data['params'] = (object) $params;
        }

        $sendSmtpEmail = new SendSmtpEmail($data);

        try {
            $this->apiInstance->sendTransacEmail($sendSmtpEmail);
            return true;
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Brevo Email Error: ' . $e->getMessage());
            return false;
        }
    }
}
