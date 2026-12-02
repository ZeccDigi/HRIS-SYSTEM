<?php

namespace App\Services;

use Symfony\Component\Mailer\Exception\TransportException;

class MailDeliveryConfiguration
{
    public function assertDeliverable(): void
    {
        $mailer = (string) config('mail.default');
        $transport = config("mail.mailers.{$mailer}.transport", $mailer);
        if ($transport === 'disabled') {
            throw new TransportException('Email sending has not been configured.');
        }
        if (in_array($transport, ['array', 'log'], true) && ! app()->environment('testing')) {
            throw new TransportException('The selected mail connection does not deliver email.');
        }
        // if ($transport === 'brevo' && blank(config('services.brevo.key'))) {
        //     throw new TransportException('Configure the email-service API key before sending email.');
        // }
        if ($transport === 'apps_script' && blank(config('services.google_apps_script.url'))) {
            throw new TransportException('Configure the Google Apps Script webhook URL before sending email.');
        }
    }
}
