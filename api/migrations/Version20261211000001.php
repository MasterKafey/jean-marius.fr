<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Avis clients : contenu en colonnes typées, sélection pour le site et verrou optimiste.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE reviews (selected BOOLEAN NOT NULL, version INT DEFAULT 1 NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, id UUID NOT NULL, text VARCHAR(1000) NOT NULL, author VARCHAR(80) NOT NULL, author_role VARCHAR(120) DEFAULT NULL, source VARCHAR(16) NOT NULL, source_url VARCHAR(500) DEFAULT NULL, rating SMALLINT DEFAULT NULL, received_on DATE DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_reviews_selected_received_on ON reviews (selected, received_on)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE reviews');
    }
}
