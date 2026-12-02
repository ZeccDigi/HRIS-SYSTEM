<?php

namespace App\Mail;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class GoogleAppsScriptTransport extends AbstractTransport
{
    public function __construct(
        private readonly string $webhookUrl,
        private readonly string $secret = '',
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if ($this->webhookUrl === '') {
            throw new TransportException('Google Apps Script webhook URL is not configured.');
        }

        $email = $message->getOriginalMessage();
        if (! $email instanceof Email) {
            throw new TransportException('The email message format is not supported.');
        }

        $to = array_map(fn (Address $addr) => $addr->getAddress(), $email->getTo());
        if (empty($to)) {
            throw new TransportException('Email recipient is missing.');
        }

        $sender = $email->getFrom()[0] ?? null;
        $cc = array_map(fn (Address $addr) => $addr->getAddress(), $email->getCc());
        $bcc = array_map(fn (Address $addr) => $addr->getAddress(), $email->getBcc());
        $replyTo = $email->getReplyTo() ? $email->getReplyTo()[0]->getAddress() : '';

        $attachments = [];
        foreach ($email->getAttachments() as $attachment) {
            $attachments[] = [
                'name' => $attachment->getFilename() ?? 'attachment',
                'mimeType' => $attachment->getMediaType().'/'.$attachment->getMediaSubtype(),
                'content' => base64_encode($attachment->getBody()),
            ];
        }

        $payload = [
            'action' => 'send',
            'secret' => $this->secret,
            'to' => implode(',', $to),
            'cc' => implode(',', $cc),
            'bcc' => implode(',', $bcc),
            'replyTo' => $replyTo,
            'fromName' => $sender?->getName() ?: config('mail.from.name', 'DMW HRIS'),
            'subject' => (string) $email->getSubject(),
            'htmlBody' => $email->getHtmlBody(),
            'textBody' => $email->getTextBody() ?? '',
            'attachments' => $attachments,
        ];

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->connectTimeout(8)
                ->timeout(25)
                ->withOptions(['allow_redirects' => ['max' => 5]])
                ->post($this->webhookUrl, $payload);
        } catch (\Throwable $exception) {
            throw new TransportException('Google Apps Script email service could not be reached.');
        }

        if (! $response->successful() || ! ($response->json('ok') ?? false)) {
            $reason = (string) ($response->json('error') ?? ('HTTP '.$response->status()));
            throw new TransportException('Google Apps Script did not accept the email: '.$reason);
        }
    }

    public function __toString(): string
    {
        return 'apps_script+https';
    }
}
