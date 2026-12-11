<?php

namespace Tests\Unit;

use App\Mail\Transport\RetryTransport;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

class RetryTransportTest extends TestCase
{
    private function email(): Email
    {
        return (new Email())->from('info@locale.test')->to('cliente@test.it')->subject('Prenotazione')->text('Ciao');
    }

    /** Trasporto finto che fallisce le prime $failures volte. */
    private function flaky(int $failures, string $error, array &$calls, string $name): \Closure
    {
        return function () use (&$failures, $error, &$calls, $name) {
            return new class($failures, $error, $calls, $name) implements TransportInterface {
                public function __construct(private int &$failures, private string $error, private array &$calls, private string $name)
                {
                }

                public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
                {
                    $this->calls[] = $this->name;

                    if ($this->failures-- > 0) {
                        throw new TransportException($this->error);
                    }

                    return new SentMessage($message, $envelope ?? new Envelope(new Address('info@locale.test'), [new Address('cliente@test.it')]));
                }

                public function __toString(): string
                {
                    return $this->name;
                }
            };
        };
    }

    public function test_after_a_short_outage_the_mail_leaves_on_the_second_round(): void
    {
        $calls = [];
        $slept = [];
        $transport = new RetryTransport([
            'smtp' => $this->flaky(1, 'Connection timed out', $calls, 'smtp'),
            'sendmail' => $this->flaky(1, 'Process failed', $calls, 'sendmail'),
        ], [3], function (int $seconds) use (&$slept) {
            $slept[] = $seconds;
        });

        $this->assertInstanceOf(SentMessage::class, $transport->send($this->email()));
        $this->assertSame([3], $slept);
        $this->assertSame(['smtp', 'sendmail', 'smtp'], $calls);
    }

    public function test_sendmail_is_tried_before_waiting(): void
    {
        $calls = [];
        $slept = [];
        $transport = new RetryTransport([
            'smtp' => $this->flaky(9, 'Authentication failed', $calls, 'smtp'),
            'sendmail' => $this->flaky(0, '', $calls, 'sendmail'),
        ], [3], function (int $seconds) use (&$slept) {
            $slept[] = $seconds;
        });

        $transport->send($this->email());

        $this->assertSame([], $slept);
        $this->assertSame(['smtp', 'sendmail'], $calls);
    }

    public function test_when_everything_fails_every_reason_is_kept(): void
    {
        $calls = [];
        $transport = new RetryTransport([
            'smtp' => $this->flaky(9, 'Expected response code "250" but got code "451"', $calls, 'smtp'),
            'sendmail' => $this->flaky(9, 'sendmail exited with code 75', $calls, 'sendmail'),
        ], [3], fn () => null);

        try {
            $transport->send($this->email());
            $this->fail('Doveva lanciare un errore');
        } catch (TransportException $e) {
            $this->assertStringContainsString('dopo 2 giri', $e->getMessage());
            $this->assertStringContainsString('giro 1, smtp: Expected response code "250" but got code "451"', $e->getMessage());
            $this->assertStringContainsString('giro 2, sendmail: sendmail exited with code 75', $e->getMessage());
            $this->assertStringNotContainsString('All transports failed', $e->getMessage());
        }

        $this->assertCount(4, $calls);
    }
}
