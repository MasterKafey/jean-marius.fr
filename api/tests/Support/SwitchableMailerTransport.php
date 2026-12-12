<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * Double de test (décore les transports du Mailer, voir config/services_test.yaml) : quand
 * $failing est vrai, chaque envoi lève une TransportException, comme un serveur SMTP en panne.
 */
final class SwitchableMailerTransport implements TransportInterface
{
    public static bool $failing = false;

    public function __construct(#[AutowireDecorated] private readonly TransportInterface $inner) {}

    #[\Override]
    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        if (self::$failing) {
            throw new TransportException('Connexion SMTP impossible (double de test).');
        }

        return $this->inner->send($message, $envelope);
    }

    #[\Override]
    public function __toString(): string
    {
        return (string) $this->inner;
    }
}
