<?php

use App\Services\AccountEmailDeliveryService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

function accountMailConfig(): void
{
    config(['mail.default' => 'brevo', 'services.brevo.key' => 'unit-test-api-key',
        'mail.from.address' => 'sender@example.test', 'mail.from.name' => 'DMW HRIS']);
    Mail::purge('brevo');
    Http::preventStrayRequests();
}

function accountMailData(string $name = 'Ana'): array
{
    return ['name' => $name, 'username' => strtolower($name).'@dmw.gov.ph',
        'recovery_email' => strtolower($name).'.personal@example.test', 'temporary_password' => 'UnitTest-Password-123!'];
}

it('sends account-created mail through HTTPS to the personal address', function () {
    accountMailConfig();
    Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<unit-id>'], 201)]);
    $account = accountMailData();
    $result = app(AccountEmailDeliveryService::class)->send($account);
    expect($result['email_status'])->toBe('sent');
    Http::assertSent(fn ($request) => $request->hasHeader('api-key', 'unit-test-api-key')
        && $request['sender']['email'] === 'sender@example.test'
        && $request['to'][0]['email'] === 'ana.personal@example.test'
        && str_contains($request['htmlContent'], $account['temporary_password'])
        && str_contains($request['htmlContent'], 'ana@dmw.gov.ph'));
});

it('supports plain-text OTP messages and attachments without double encoding', function () {
    accountMailConfig();
    Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<otp-id>'], 201)]);
    Mail::raw('Your test OTP is 123456.', function ($message) {
        $message->to('employee@example.test')->subject('Test OTP')->attachData('test file contents', 'example.txt', ['mime' => 'text/plain']);
    });
    Http::assertSent(fn ($request) => $request['textContent'] === 'Your test OTP is 123456.'
        && $request['to'][0]['email'] === 'employee@example.test'
        && base64_decode($request['attachment'][0]['content']) === 'test file contents');
});

it('reports rejected recipients separately and continues sending the remaining accounts', function () {
    accountMailConfig();
    Http::fake(['api.brevo.com/v3/smtp/email' => Http::sequence()
        ->push(['messageId' => '<one>'], 201)->push(['message' => 'invalid recipient'], 400)->push(['messageId' => '<three>'], 201)]);
    $results = app(AccountEmailDeliveryService::class)->sendBatch([accountMailData('Ana'), accountMailData('Ben'), accountMailData('Cara')]);
    expect(array_column($results, 'email_status'))->toBe(['sent', 'failed', 'sent']);
    Http::assertSentCount(3);
});

it('does not report success when the service rejects authentication or returns no message id', function ($status, $response) {
    accountMailConfig();
    Http::fake(['api.brevo.com/v3/smtp/email' => Http::response($response, $status)]);
    expect(app(AccountEmailDeliveryService::class)->send(accountMailData())['email_status'])->toBe('failed');
})->with([[401, ['message' => 'not allowed']], [201, []], [500, ['message' => 'unavailable']]]);

it('fails safely without sending when the API key is missing or mail is disabled', function () {
    accountMailConfig();
    config(['services.brevo.key' => null]);
    Http::fake();
    expect(app(AccountEmailDeliveryService::class)->send(accountMailData())['email_status'])->toBe('failed');
    config(['mail.default' => 'disabled']);
    expect(app(AccountEmailDeliveryService::class)->send(accountMailData())['email_status'])->toBe('failed');
    Http::assertNothingSent();
});

it('never counts a log-only mail connection as delivery outside tests', function () {
    Mail::fake();
    $this->app->instance('env', 'production');
    config(['mail.default' => 'log']);
    expect(app(AccountEmailDeliveryService::class)->send(accountMailData())['email_status'])->toBe('failed');
    Mail::assertNothingSent();
});

it('stops repeat API requests after a service-wide failure', function () {
    accountMailConfig();
    Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['message' => 'quota exhausted'], 429)]);
    $results = app(AccountEmailDeliveryService::class)->sendBatch([accountMailData('Ana'), accountMailData('Ben')]);
    expect(array_column($results, 'email_status'))->toBe(['failed', 'failed']);
    Http::assertSentCount(1);
});

it('checks the HTTPS account and sender without sending a message', function () {
    accountMailConfig();
    Http::fake([
        'api.brevo.com/v3/account' => Http::response(['relay' => ['enabled' => true]], 200),
        'api.brevo.com/v3/senders' => Http::response(['senders' => [['email' => 'sender@example.test', 'active' => true]]], 200),
    ]);
    $this->artisan('hris:mail-check')->assertExitCode(0);
    Http::assertNotSent(fn ($request) => $request->method() === 'POST');
});

it('rejects an unverified sender in the connection check', function () {
    accountMailConfig();
    Http::fake([
        'api.brevo.com/v3/account' => Http::response([], 200),
        'api.brevo.com/v3/senders' => Http::response(['senders' => []], 200),
    ]);
    $this->artisan('hris:mail-check')->assertExitCode(1);
    Http::assertNotSent(fn ($request) => $request->method() === 'POST');
});
