<?php

declare(strict_types=1);

namespace App\Contact\Domain;

interface ContactMessageRepository
{
    public function save(ContactMessage $message): void;

    /**
     * @throws ContactMessageNotFound
     */
    public function get(string $id): ContactMessage;

    public function delete(ContactMessage $message): void;

    /**
     * Les non lus d'abord, puis du plus récemment reçu au plus ancien.
     *
     * @return list<ContactMessage>
     */
    public function list(): array;

    public function countUnread(): int;

    /**
     * Efface les messages reçus strictement avant $cutoff.
     *
     * @return int nombre de messages effacés
     */
    public function deleteReceivedBefore(\DateTimeImmutable $cutoff): int;
}
