<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Pages fixes et études de cas : contenus et révisions en jsonb, verrou optimiste ; les 4 pages, vides.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE pages (content JSONB NOT NULL, pending_revision JSONB DEFAULT NULL, version INT DEFAULT 1 NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, key VARCHAR(32) NOT NULL, PRIMARY KEY (key))');
        // Contenu vide : la forme exacte de PageContent::toArray() (vérifiée par PageRepositoryTest).
        $this->addSql(<<<'SQL'
            INSERT INTO pages (key, content, pending_revision, version, updated_at)
            SELECT key, '{"seoTitle": null, "description": "", "blocks": []}', NULL, 1, NOW()
            FROM (VALUES ('accueil'), ('offre'), ('a-propos'), ('realisations')) AS page (key)
            SQL);

        $this->addSql('CREATE TABLE case_studies (status VARCHAR(16) NOT NULL, published_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, content JSONB NOT NULL, pending_revision JSONB DEFAULT NULL, former_slugs JSONB NOT NULL, version INT DEFAULT 1 NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, id UUID NOT NULL, slug VARCHAR(100) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_case_studies_status_published_at ON case_studies (status, published_at)');
        $this->addSql('CREATE UNIQUE INDEX uniq_case_studies_slug ON case_studies (slug)');
        // La colonne slug recopie content.slug à chaque écriture (voir CaseStudySlugColumn) :
        // l'agrégat n'a pas de propriété slug, et la copie ne peut pas diverger.
        $this->addSql(<<<'SQL'
            CREATE FUNCTION case_studies_copy_slug() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                NEW.slug := NEW.content ->> 'slug';
                RETURN NEW;
            END;
            $$
            SQL);
        $this->addSql('CREATE TRIGGER case_studies_copy_slug BEFORE INSERT OR UPDATE ON case_studies FOR EACH ROW EXECUTE FUNCTION case_studies_copy_slug()');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE case_studies');
        $this->addSql('DROP FUNCTION case_studies_copy_slug()');
        $this->addSql('DROP TABLE pages');
    }
}
