<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210000007 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Média : images téléversées, et clés étrangères des couvertures (articles et révisions).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE media (id UUID NOT NULL, sha256 VARCHAR(64) NOT NULL, file VARCHAR(40) NOT NULL, mime_type VARCHAR(32) NOT NULL, width INT NOT NULL, height INT NOT NULL, bytes INT NOT NULL, uploaded_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_media_sha256 ON media (sha256)');
        $this->addSql('CREATE UNIQUE INDEX uniq_media_file ON media (file)');

        // Un média utilisé comme couverture ne peut pas être supprimé. La table article_revisions
        // est écrite en DBAL, hors mapping : sa clé n'existe que dans cette migration.
        // Pas d'index sur cover_media_id : aucun média n'est jamais supprimé, la vérification RESTRICT est rare.
        $this->addSql('ALTER TABLE articles ADD CONSTRAINT fk_articles_cover_media_id FOREIGN KEY (cover_media_id) REFERENCES media (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE article_revisions ADD CONSTRAINT fk_article_revisions_cover_media_id FOREIGN KEY (cover_media_id) REFERENCES media (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article_revisions DROP CONSTRAINT fk_article_revisions_cover_media_id');
        $this->addSql('ALTER TABLE articles DROP CONSTRAINT fk_articles_cover_media_id');
        $this->addSql('DROP TABLE media');
    }
}
