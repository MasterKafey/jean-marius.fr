<?php

declare(strict_types=1);

namespace App\Settings\Infrastructure\Doctrine;

use App\Settings\Domain\SiteSettings;
use App\Settings\Domain\SiteSettingsRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineSiteSettingsRepository implements SiteSettingsRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    #[\Override]
    public function find(): ?SiteSettings
    {
        return $this->entityManager->find(SiteSettings::class, SiteSettings::ID);
    }

    #[\Override]
    public function save(SiteSettings $settings): void
    {
        $this->entityManager->persist($settings);
        $this->entityManager->flush();
    }
}
