<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Mail;

use App\Contact\Domain\ContactMessage;
use App\Contact\Domain\ContactNotificationFailed;
use App\Contact\Domain\ContactNotifier;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * E-mail de notification à Jean, en texte brut uniquement : aucune partie
 * HTML ni gabarit, le texte du visiteur y figure tel quel, sans jamais être
 * interprété. Réponse directe au visiteur par Reply-To.
 */
final readonly class MailerContactNotifier implements ContactNotifier
{
    private const string SUBJECT_PREFIX = '[jean-marius.fr] ';

    public function __construct(
        private MailerInterface $mailer,
        #[Autowire(env: 'CONTACT_NOTIFY_TO')]
        private string $to,
        #[Autowire(env: 'CONTACT_NOTIFY_FROM')]
        private string $from,
        #[Autowire(env: 'SITE_URL')]
        private string $siteUrl,
    ) {}

    #[\Override]
    public function notify(ContactMessage $message): void
    {
        $content = $message->content();
        $email = new Email()
            ->from(new Address($this->from))
            ->to(new Address($this->to))
            ->replyTo(new Address($content->email))
            // Objet sur une ligne : les retours à la ligne saisis deviennent des espaces.
            ->subject(self::SUBJECT_PREFIX . preg_replace('/\s+/u', ' ', $content->subject))
            ->text($this->body($message));

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            throw ContactNotificationFailed::forMessage($message->id(), $e);
        }
    }

    private function body(ContactMessage $message): string
    {
        $content = $message->content();

        return implode("\n", [
            'Nouveau message reçu sur jean-marius.fr.',
            '',
            'Nom : ' . $content->name,
            'E-mail : ' . $content->email,
            'Objet : ' . $content->subject,
            '',
            'Message :',
            $content->message,
            '',
            'Voir dans l\'admin : ' . rtrim($this->siteUrl, '/') . '/admin/messages/' . $message->id(),
            '',
        ]);
    }
}
