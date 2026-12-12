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
     * @param ContactMessageStatus|null $only seulement ce statut ; null : tous sauf les indésirables
     *
     * @return list<ContactMessage>
     */
    public function list(?ContactMessageStatus $only = null): array;

    public function countUnread(): int;

    /**
     * Un message de même empreinte (MessageFingerprint), quel que soit son
     * statut, a-t-il été reçu à partir de $since (inclus) ?
     */
    public function existsWithFingerprintSince(string $hash, \DateTimeImmutable $since): bool;

    /**
     * Messages non indésirables reçus à partir de $since (inclus).
     */
    public function countNotSpamSince(\DateTimeImmutable $since): int;

    /**
     * Efface les messages reçus strictement avant $cutoff, quel que soit leur statut.
     *
     * @return int nombre de messages effacés
     */
    public function deleteReceivedBefore(\DateTimeImmutable $cutoff): int;

    /**
     * Efface les messages indésirables reçus strictement avant $before.
     *
     * @return int nombre de messages effacés
     */
    public function deleteSpamReceivedBefore(\DateTimeImmutable $before): int;
}
