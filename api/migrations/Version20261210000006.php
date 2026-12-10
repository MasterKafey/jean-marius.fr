<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210000006 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Blog : catégories, articles (contenu en ligne, verrou optimiste), révision en attente et anciens slugs.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE categories (id UUID NOT NULL, name VARCHAR(60) NOT NULL, slug VARCHAR(100) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_categories_slug ON categories (slug)');

        $this->addSql('CREATE TABLE articles (id UUID NOT NULL, status VARCHAR(16) NOT NULL, published_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, version INT DEFAULT 1 NOT NULL, title VARCHAR(120) NOT NULL, seo_title VARCHAR(70) DEFAULT NULL, slug VARCHAR(100) NOT NULL, description VARCHAR(160) NOT NULL, body TEXT NOT NULL, category_id UUID DEFAULT NULL, cover_media_id UUID DEFAULT NULL, cover_alt VARCHAR(200) DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_articles_slug ON articles (slug)');
        $this->addSql('CREATE INDEX idx_articles_status_published_at ON articles (status, published_at)');
        $this->addSql('CREATE INDEX idx_articles_category_id ON articles (category_id)');
        $this->addSql('ALTER TABLE articles ADD CONSTRAINT fk_articles_category_id FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT');

        // Tables écrites en DBAL (ArticleSideTables), exclues de schema:validate par schema_filter.
        // Une seule révision par article ; sa catégorie est protégée comme celle du contenu en ligne.
        $this->addSql('CREATE TABLE article_revisions (article_id UUID NOT NULL, title VARCHAR(120) NOT NULL, seo_title VARCHAR(70) DEFAULT NULL, slug VARCHAR(100) NOT NULL, description VARCHAR(160) NOT NULL, body TEXT NOT NULL, category_id UUID DEFAULT NULL, cover_media_id UUID DEFAULT NULL, cover_alt VARCHAR(200) DEFAULT NULL, author_id UUID NOT NULL, author_role VARCHAR(16) NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (article_id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_article_revisions_slug ON article_revisions (slug)');
        $this->addSql('CREATE INDEX idx_article_revisions_category_id ON article_revisions (category_id)');
        $this->addSql('ALTER TABLE article_revisions ADD CONSTRAINT fk_article_revisions_article_id FOREIGN KEY (article_id) REFERENCES articles (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE article_revisions ADD CONSTRAINT fk_article_revisions_category_id FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT');

        // Un ancien slug n'appartient qu'à un article (clé primaire) ; position garde l'ordre.
        $this->addSql('CREATE TABLE article_former_slugs (slug VARCHAR(100) NOT NULL, article_id UUID NOT NULL, position INT NOT NULL, PRIMARY KEY (slug))');
        $this->addSql('CREATE INDEX idx_article_former_slugs_article_id ON article_former_slugs (article_id)');
        $this->addSql('ALTER TABLE article_former_slugs ADD CONSTRAINT fk_article_former_slugs_article_id FOREIGN KEY (article_id) REFERENCES articles (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE article_former_slugs');
        $this->addSql('DROP TABLE article_revisions');
        $this->addSql('DROP TABLE articles');
        $this->addSql('DROP TABLE categories');
    }
}
