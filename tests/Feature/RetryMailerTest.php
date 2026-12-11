<?php

namespace Tests\Feature;

use App\Mail\Transport\RetryTransport;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RetryMailerTest extends TestCase
{
    public function test_the_retry_transport_is_registered_and_sends(): void
    {
        config(['mail.mailers.transactional' => ['transport' => 'retry', 'mailers' => ['array'], 'waits' => [0]]]);

        $transport = Mail::mailer('transactional')->getSymfonyTransport();
        $this->assertInstanceOf(RetryTransport::class, $transport);
        $this->assertSame('retry(array)', (string) $transport);

        Mail::mailer('transactional')->raw('Ciao', fn ($m) => $m->to('cliente@test.it')->subject('Prova'));
    }

    public function test_smtp_in_the_env_means_transactional(): void
    {
        $config = require config_path('mail.php');

        $this->assertSame('retry', $config['mailers']['transactional']['transport']);
        $this->assertSame(['smtp', 'sendmail'], $config['mailers']['transactional']['mailers']);
        $this->assertSame('array', config('mail.mailers.transactional.transport'));
    }
}
