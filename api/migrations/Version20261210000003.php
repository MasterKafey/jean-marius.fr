<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table audit_entries (journal d\'audit : auteur, action, sujet, charge utile JSON).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE audit_entries (id UUID NOT NULL, occurred_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, actor_account_id UUID NOT NULL, actor_role VARCHAR(16) NOT NULL, action VARCHAR(64) NOT NULL, subject_type VARCHAR(64) NOT NULL, subject_id VARCHAR(64) NOT NULL, payload JSON NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_audit_entries_occurred_at ON audit_entries (occurred_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE audit_entries');
    }
}
