<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Avis clients : le lien vers l\'avis d\'origine devient obligatoire (sources Malt, Codeur, LinkedIn).';
    }

    public function up(Schema $schema): void
    {
        // Aucun avis n'existe encore : pas de reprise de données.
        $this->addSql('ALTER TABLE reviews ALTER source_url SET NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE reviews ALTER source_url DROP NOT NULL');
    }
}
