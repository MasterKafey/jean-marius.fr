<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Pages fixes contact et mentions-legales : vides, à la version 1.';
    }

    public function up(Schema $schema): void
    {
        // Même forme vide que les 4 premières pages ; idempotent.
        $this->addSql(<<<'SQL'
            INSERT INTO pages (key, content, pending_revision, version, updated_at)
            SELECT key, '{"seoTitle": null, "description": "", "blocks": []}', NULL, 1, NOW()
            FROM (VALUES ('contact'), ('mentions-legales')) AS page (key)
            ON CONFLICT DO NOTHING
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM pages WHERE key IN ('contact', 'mentions-legales')");
    }
}
