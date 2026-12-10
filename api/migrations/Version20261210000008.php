<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210000008 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Blog : dates de création et de dernière modification des articles (vue d\'administration).';
    }

    public function up(Schema $schema): void
    {
        // Les lignes existantes prennent la date de la migration ; la valeur par défaut est
        // ensuite retirée : c'est le domaine qui date chaque article.
        $this->addSql('ALTER TABLE articles ADD created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL');
        $this->addSql('ALTER TABLE articles ADD updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL');
        $this->addSql('ALTER TABLE articles ALTER created_at DROP DEFAULT');
        $this->addSql('ALTER TABLE articles ALTER updated_at DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE articles DROP updated_at');
        $this->addSql('ALTER TABLE articles DROP created_at');
    }
}
