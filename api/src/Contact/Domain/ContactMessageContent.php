<?php

declare(strict_types=1);

namespace App\Contact\Domain;

use App\Shared\Domain\EmailAddress;
use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

/**
 * Ce que le visiteur a écrit. Toujours valide : fromArray() refuse une
 * saisie invalide en réunissant toutes ses violations. Les textes sont
 * rognés et leurs fins de ligne ramenées à LF ; ils sont gardés tels quels
 * (aucun HTML n'est interprété ni retiré).
 */
final readonly class ContactMessageContent
{
    public const int NAME_MAX = 100;
    public const int SUBJECT_MAX = 150;
    public const int MESSAGE_MAX = 5000;

    private function __construct(
        public string $name,
        public string $email,
        public string $subject,
        public string $message,
    ) {}

    /**
     * Lecture tolérante (voir Fields) : une valeur d'un autre type est lue comme absente.
     *
     * @param array<mixed> $data forme de toArray()
     *
     * @throws InvalidContactMessage
     */
    public static function fromArray(array $data): self
    {
        $violations = new Violations();

        $name = Fields::text($data, 'name');
        $violations->required('name', $name, self::NAME_MAX);
        $email = Fields::text($data, 'email');
        if ('' === $email) {
            $violations->add('email', Violations::REQUIRED);
        } elseif (!EmailAddress::isValid($email)) {
            $violations->add('email', EmailAddress::INVALID);
        }
        $subject = Fields::text($data, 'subject');
        $violations->required('subject', $subject, self::SUBJECT_MAX);
        $message = Fields::text($data, 'message');
        $violations->required('message', $message, self::MESSAGE_MAX);

        if ([] !== $violations->all()) {
            throw InvalidContactMessage::withViolations($violations->all());
        }

        return new self($name, $email, $subject, $message);
    }

    /**
     * @return array{name: string, email: string, subject: string, message: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'email' => $this->email, 'subject' => $this->subject, 'message' => $this->message];
    }
}
