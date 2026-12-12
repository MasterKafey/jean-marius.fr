<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Date du dernier changement du contenu en ligne (articles et études de cas), reprise de updated_at.';
    }

    public function up(Schema $schema): void
    {
        foreach (['articles', 'case_studies'] as $table) {
            $this->addSql(\sprintf('ALTER TABLE %s ADD content_updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL', $table));
            $this->addSql(\sprintf('UPDATE %s SET content_updated_at = updated_at', $table));
            $this->addSql(\sprintf('ALTER TABLE %s ALTER content_updated_at SET NOT NULL', $table));
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE articles DROP content_updated_at');
        $this->addSql('ALTER TABLE case_studies DROP content_updated_at');
    }
}
