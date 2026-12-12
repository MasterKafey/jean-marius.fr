<?php

declare(strict_types=1);

namespace App\Contact\Application;

use App\Contact\Domain\ContactMessage;
use App\Contact\Domain\ContactMessageContent;
use App\Contact\Domain\ContactMessageRepository;
use App\Contact\Domain\ContactNotificationFailed;
use App\Contact\Domain\ContactNotifier;
use App\Contact\Domain\InvalidContactMessage;
use App\Contact\Domain\MessageFingerprint;
use App\Contact\Domain\SpamRules;
use App\Shared\Domain\UuidV7;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Valide, décide de la quarantaine, enregistre, puis notifie. Le message est
 * enregistré avant l'envoi de l'e-mail : si l'envoi échoue, il reste dans
 * l'admin et l'échec est journalisé avec son seul identifiant (aucune donnée
 * du visiteur). Un message en quarantaine est enregistré « indésirable » et
 * ne déclenche aucun e-mail. La réception n'est pas auditée.
 */
final readonly class SubmitContactMessageHandler
{
    /**
     * @param int $dailyLimit messages non indésirables acceptés sur 24 h glissantes (CONTACT_DAILY_LIMIT ; valeur par défaut dans services.yaml, seule source) ; au-delà, quarantaine
     */
    public function __construct(
        private ContactMessageRepository $messages,
        private ContactNotifier $notifier,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private int $dailyLimit,
    ) {}

    /**
     * @return string identifiant du message enregistré
     *
     * @throws InvalidContactMessage
     */
    public function __invoke(SubmitContactMessage $command): string
    {
        $content = ContactMessageContent::fromArray($command->fields);
        $now = $this->clock->now();
        $quarantined = $this->isSuspect($content, $command->proofValid, $now);
        $message = ContactMessage::receive(UuidV7::generate($now), $content, $now, $quarantined);
        $this->messages->save($message);

        if ($quarantined) {
            return $message->id();
        }

        try {
            $this->notifier->notify($message);
        } catch (ContactNotificationFailed) {
            $this->logger->error(
                \sprintf('Notification du message de contact %s impossible.', $message->id()),
                ['messageId' => $message->id()],
            );
        }

        return $message->id();
    }

    /**
     * Règles dans l'ordre : balisage, liens, doublon, volume, preuve. Les
     * premières, sans requête, court-circuitent les suivantes.
     */
    private function isSuspect(ContactMessageContent $content, bool $proofValid, \DateTimeImmutable $now): bool
    {
        return SpamRules::hasMarkup($content->subject, $content->message)
            || SpamRules::hasTooManyLinks($content->message)
            || $this->messages->existsWithFingerprintSince(MessageFingerprint::of($content->message), $now->modify(SpamRules::DUPLICATE_WINDOW))
            || $this->messages->countNotSpamSince($now->modify(SpamRules::VOLUME_WINDOW)) >= $this->dailyLimit
            || !$proofValid;
    }
}
