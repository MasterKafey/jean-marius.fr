<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Doctrine;

use App\Contact\Domain\ContactMessage;
use App\Contact\Domain\ContactMessageNotFound;
use App\Contact\Domain\ContactMessageRepository;
use App\Contact\Domain\ContactMessageStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineContactMessageRepository implements ContactMessageRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    #[\Override]
    public function save(ContactMessage $message): void
    {
        $this->entityManager->persist($message);
        $this->entityManager->flush();
    }

    #[\Override]
    public function get(string $id): ContactMessage
    {
        $message = Uuid::isValid($id) ? $this->entityManager->find(ContactMessage::class, $id) : null;

        return $message ?? throw ContactMessageNotFound::withId($id);
    }

    #[\Override]
    public function delete(ContactMessage $message): void
    {
        $this->entityManager->remove($message);
        $this->entityManager->flush();
    }

    #[\Override]
    public function list(): array
    {
        $result = $this->entityManager->createQueryBuilder()
            ->select('m')
            ->addSelect('CASE WHEN m.status = :unread THEN 0 ELSE 1 END AS HIDDEN readRank')
            ->from(ContactMessage::class, 'm')
            ->orderBy('readRank', \SortDirection::Ascending)
            ->addOrderBy('m.receivedAt', \SortDirection::Descending)
            ->addOrderBy('m.id', \SortDirection::Descending)
            ->setParameter('unread', ContactMessageStatus::Unread->value)
            ->getQuery()
            ->getResult();
        \assert(\is_array($result));

        return array_values(array_filter($result, static fn(mixed $message): bool => $message instanceof ContactMessage));
    }

    #[\Override]
    public function countUnread(): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(m.id)')
            ->from(ContactMessage::class, 'm')
            ->where('m.status = :unread')
            ->setParameter('unread', ContactMessageStatus::Unread->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Effacement en une requête : les messages purgés ne sont pas chargés.
     */
    #[\Override]
    public function deleteReceivedBefore(\DateTimeImmutable $cutoff): int
    {
        $deleted = $this->entityManager->createQueryBuilder()
            ->delete(ContactMessage::class, 'm')
            ->where('m.receivedAt < :cutoff')
            ->setParameter('cutoff', $cutoff, 'datetimetz_immutable')
            ->getQuery()
            ->execute();
        \assert(\is_int($deleted));

        return $deleted;
    }
}
