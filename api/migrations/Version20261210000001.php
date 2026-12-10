<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table availability et ligne initiale "site" (disponible).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE availability (id VARCHAR(16) NOT NULL, status VARCHAR(16) NOT NULL, available_from DATE DEFAULT NULL, message VARCHAR(140) DEFAULT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql("INSERT INTO availability (id, status, available_from, message, updated_at) VALUES ('site', 'available', NULL, NULL, NOW())");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE availability');
    }
}
