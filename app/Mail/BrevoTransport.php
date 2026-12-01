<?php

namespace App\Mail;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class BrevoTransport extends AbstractTransport
{
    private bool $unavailable = false;

    public function __construct(private readonly string $apiKey)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if ($this->apiKey === '' || $this->unavailable) {
            throw new TransportException('The email service is not configured or is temporarily unavailable.');
        }
        $email = $message->getOriginalMessage();
        if (! $email instanceof Email) {
            throw new TransportException('The email message format is not supported.');
        }
        $sender = $email->getFrom()[0] ?? null;
        if (! $sender) {
            throw new TransportException('Configure a verified sender address before sending email.');
        }
        $address = fn (Address $value) => array_filter(['email' => $value->getAddress(), 'name' => $value->getName()], fn ($part) => $part !== '');
        $payload = ['sender' => $address($sender), 'subject' => $email->getSubject()];
        foreach (['to' => $email->getTo(), 'cc' => $email->getCc(), 'bcc' => $email->getBcc()] as $key => $recipients) {
            if ($recipients) {
                $payload[$key] = array_map($address, $recipients);
            }
        }
        if ($email->getReplyTo()) {
            $payload['replyTo'] = $address($email->getReplyTo()[0]);
        }
        if ($email->getHtmlBody() !== null) {
            $payload['htmlContent'] = $email->getHtmlBody();
        } else {
            $payload['textContent'] = $email->getTextBody() ?? '';
        }
        foreach ($email->getAttachments() as $attachment) {
            if ($attachment->getDisposition() === 'inline') {
                throw new TransportException('Inline email attachments are not supported by this email connection.');
            }
            $payload['attachment'][] = ['name' => $attachment->getFilename() ?? 'attachment', 'content' => base64_encode($attachment->getBody())];
        }
        try {
            $response = Http::withHeaders(['api-key' => $this->apiKey])->acceptJson()->asJson()
                ->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false])
                ->post('https://api.brevo.com/v3/smtp/email', $payload);
        } catch (\Throwable $exception) {
            $this->unavailable = true;
            throw new TransportException('The email service could not be reached.');
        }
        if (! $response->successful() || ! is_string($response->json('messageId')) || $response->json('messageId') === '') {
            if (in_array($response->status(), [401, 403, 429], true) || $response->serverError()) {
                $this->unavailable = true;
            }
            // Do not include API responses: they may contain recipient details or message contents.
            throw new TransportException('The email service did not accept the message (HTTP '.$response->status().').');
        }
        $message->setMessageId($response->json('messageId'));
    }

    public function __toString(): string
    {
        return 'brevo+https';
    }
}
