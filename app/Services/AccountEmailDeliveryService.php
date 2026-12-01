<?php

namespace App\Services;

use App\Mail\HrisAccountCreatedMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AccountEmailDeliveryService
{
    public function send(array $account): array
    {
        try {
            app(MailDeliveryConfiguration::class)->assertDeliverable();
            $sent = Mail::to($account['recovery_email'])->send(new HrisAccountCreatedMail(
                $account['name'], $account['username'], $account['temporary_password'],
            ));
            if ($sent === null && ! app()->environment('testing')) {
                throw new \RuntimeException('The email message was not accepted for sending.');
            }

            return ['email_status' => 'sent', 'email_message' => 'Sent'];
        } catch (\Throwable $exception) {
            Log::warning('Employee account email could not be sent.', ['exception' => $exception::class]);

            return ['email_status' => 'failed', 'email_message' => 'Not sent. Check the mail connection or use the downloaded login details.'];
        }
    }

    public function sendBatch(array $accounts): array
    {
        foreach ($accounts as &$account) {
            $account = [...$account, ...$this->send($account)];
        }
        unset($account);

        return $accounts;
    }
}
