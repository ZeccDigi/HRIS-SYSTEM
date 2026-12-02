<?php

namespace App\Console\Commands;

use App\Services\MailDeliveryConfiguration;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class CheckMailConnection extends Command
{
    protected $signature = 'hris:mail-check';

    protected $description = 'Check email configuration and authentication without sending a message or displaying credentials';

    public function handle(): int
    {
        try {
            app(MailDeliveryConfiguration::class)->assertDeliverable();
            $mailer = (string) config('mail.default');
            $transport = config("mail.mailers.{$mailer}.transport", $mailer);
            if ($transport === 'smtp') {
                $connection = Mail::mailer($mailer)->getSymfonyTransport();
                $connection->start();
                $connection->stop();
                $this->info('SMTP connection and authentication succeeded. No email was sent.');

                return self::SUCCESS;
            }
            // if ($transport === 'brevo') {
            //     $client = Http::withHeaders(['api-key' => config('services.brevo.key')])->acceptJson()
            //         ->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false]);
            //     $account = $client->get('https://api.brevo.com/v3/account');
            //     if (! $account->successful()) {
            //         $this->error('The email-service API key was not accepted.');
            //
            //         return self::FAILURE;
            //     }
            //     $senders = $client->get('https://api.brevo.com/v3/senders');
            //     $from = strtolower((string) config('mail.from.address'));
            //     $verified = $senders->successful() && collect($senders->json('senders', []))
            //         ->contains(fn ($sender) => strtolower($sender['email'] ?? '') === $from && ($sender['active'] ?? false));
            //     if (! $verified) {
            //         $this->error('The configured sender is not active in the email service. Verify that sender first.');
            //
            //         return self::FAILURE;
            //     }
            //     $this->info('HTTPS email connection and sender verification succeeded. No email was sent.');
            //
            //     return self::SUCCESS;
            // }
            if ($transport === 'apps_script') {
                $response = Http::acceptJson()->asJson()
                    ->connectTimeout(8)->timeout(15)
                    ->withOptions(['allow_redirects' => ['max' => 5]])
                    ->post((string) config('services.google_apps_script.url'), [
                        'action' => 'ping',
                        'secret' => (string) config('services.google_apps_script.secret'),
                    ]);
                if (! $response->successful() || ! ($response->json('ok') ?? false)) {
                    $this->error('Google Apps Script webhook check failed: '.($response->json('error') ?? ('HTTP '.$response->status())));

                    return self::FAILURE;
                }
                $this->info('Google Apps Script HTTPS connection succeeded. No email was sent.');

                return self::SUCCESS;
            }
            $this->warn('The configured transport requires its own delivery check. No email was sent.');

            return self::FAILURE;
        } catch (\Throwable $exception) {
            $this->error('Email connection check failed. Verify the mailer, credentials, sender verification and network access. No email was sent.');

            return self::FAILURE;
        }
    }
}
