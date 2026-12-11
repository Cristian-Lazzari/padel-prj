<?php

namespace App\Mail\Transport;

use Closure;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * Prova i mailer in ordine (la casella del locale, poi sendmail) e, se
 * falliscono tutti, aspetta qualche secondo e rifà il giro.
 *
 * Portato dal gestionale ristoranti (template-pro-be) l'11/12/2026. Lì era
 * nato perché a Classico una conferma di prenotazione non è partita:
 * per pochi secondi sia l'SMTP sia sendmail hanno rifiutato; un
 * secondo dopo la posta funzionava di nuovo. Il failover di Symfony in quel
 * caso dice solo "All transports failed." e il motivo vero si perdeva: qui
 * ogni errore resta nel messaggio dell'eccezione, che finisce nel log e
 * nell'avviso. Ogni tentativo crea trasporti nuovi, perché quelli di un giro
 * fallito restano "morti" per un minuto.
 */
class RetryTransport implements TransportInterface
{
    /**
     * @param  array<string, Closure(): TransportInterface>  $transports  nome => fabbrica, in ordine di prova
     * @param  int[]  $waits  secondi di attesa prima di ogni giro dopo il primo
     * @param  (Closure(int): void)|null  $sleep  per i test
     */
    public function __construct(
        private array $transports,
        private array $waits = [3],
        private ?Closure $sleep = null,
    ) {
        if ($transports === []) {
            throw new TransportException('RetryTransport: nessun mailer configurato.');
        }
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $errors = [];
        $rounds = array_merge([0], $this->waits);

        foreach ($rounds as $round => $wait) {
            if ($wait > 0) {
                ($this->sleep ?? fn (int $seconds) => sleep($seconds))($wait);
            }

            foreach ($this->transports as $name => $make) {
                try {
                    return $make()->send($message, $envelope);
                } catch (TransportExceptionInterface $e) {
                    $errors[] = sprintf('giro %d, %s: %s', $round + 1, $name, trim($e->getMessage()));
                }
            }
        }

        throw new TransportException('Mail non inviata dopo ' . count($rounds) . ' giri (' . implode(' | ', $errors) . ')');
    }

    public function __toString(): string
    {
        return 'retry(' . implode(' ', array_keys($this->transports)) . ')';
    }
}
