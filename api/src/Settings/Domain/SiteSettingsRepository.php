<?php

declare(strict_types=1);

namespace App\Settings\Domain;

interface SiteSettingsRepository
{
    /** Null tant que personne n'a enregistré de réglage (valeurs par défaut). */
    public function find(): ?SiteSettings;

    public function save(SiteSettings $settings): void;
}
