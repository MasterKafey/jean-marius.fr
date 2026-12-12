<?php

declare(strict_types=1);

namespace App\Contact\Application;

/**
 * Envoi d'un visiteur, déjà passé par le champ piège, le jeton et la limite
 * de débit (adaptateur HTTP).
 */
final readonly class SubmitContactMessage
{
    /**
     * @param array<mixed> $fields     name, email, subject, message (lecture tolérante)
     * @param bool         $proofValid preuve ALTCHA présente, valide, non expirée et pas encore utilisée ; false : quarantaine
     */
    public function __construct(
        public array $fields,
        public bool $proofValid,
    ) {}
}
