<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Messages de contact : réservés à Jean, purgés au bout de 12 mois.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE contact_messages (id UUID NOT NULL, status VARCHAR(16) NOT NULL, received_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, name VARCHAR(100) NOT NULL, email VARCHAR(180) NOT NULL, subject VARCHAR(150) NOT NULL, message VARCHAR(5000) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_contact_messages_status_received_at ON contact_messages (status, received_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE contact_messages');
    }
}
