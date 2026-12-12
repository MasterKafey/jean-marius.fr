<?php

declare(strict_types=1);

namespace App\Contact\Application;

use App\Contact\Domain\ContactMessage;

/**
 * Message de contact vu par Jean. receivedAt est rendu en ISO 8601 avec le
 * décalage qu'a Europe/Paris à cet instant ; status est la valeur stockée
 * (non_lu, lu, traite, indesirable).
 */
final readonly class ContactMessageView
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public string $subject,
        public string $message,
        public string $status,
        public string $receivedAt,
    ) {}

    public static function from(ContactMessage $message): self
    {
        $content = $message->content();

        return new self(
            $message->id(),
            $content->name,
            $content->email,
            $content->subject,
            $content->message,
            $message->status()->value,
            $message->receivedAt()->setTimezone(new \DateTimeZone('Europe/Paris'))->format(\DATE_ATOM),
        );
    }
}
