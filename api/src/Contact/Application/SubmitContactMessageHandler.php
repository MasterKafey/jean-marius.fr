<?php

declare(strict_types=1);

namespace App\Contact\Application;

use App\Contact\Domain\ContactMessage;
use App\Contact\Domain\ContactMessageContent;
use App\Contact\Domain\ContactMessageRepository;
use App\Contact\Domain\ContactNotificationFailed;
use App\Contact\Domain\ContactNotifier;
use App\Contact\Domain\InvalidContactMessage;
use App\Shared\Domain\UuidV7;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Valide, enregistre, puis notifie. Le message est enregistré avant l'envoi
 * de l'e-mail : si l'envoi échoue, il reste dans l'admin et l'échec est
 * journalisé avec son seul identifiant (aucune donnée du visiteur).
 * La réception n'est pas auditée.
 */
final readonly class SubmitContactMessageHandler
{
    public function __construct(
        private ContactMessageRepository $messages,
        private ContactNotifier $notifier,
        private ClockInterface $clock,
        private LoggerInterface $logger,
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
        $message = ContactMessage::receive(UuidV7::generate($now), $content, $now);
        $this->messages->save($message);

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
}
