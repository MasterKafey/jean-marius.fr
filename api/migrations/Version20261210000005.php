<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210000005 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table site_settings (singleton "site", créé au premier enregistrement).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE site_settings (id VARCHAR(16) NOT NULL, agent_can_publish BOOLEAN NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE site_settings');
    }
}
