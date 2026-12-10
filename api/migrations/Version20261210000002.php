<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tables accounts et api_tokens (identité : comptes, jetons stockés par empreinte SHA-256).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE accounts (id UUID NOT NULL, email VARCHAR(180) NOT NULL, password_hash VARCHAR(255) NOT NULL, role VARCHAR(16) NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_accounts_email ON accounts (email)');
        $this->addSql('CREATE TABLE api_tokens (id UUID NOT NULL, account_id UUID NOT NULL, kind VARCHAR(16) NOT NULL, name VARCHAR(100) NOT NULL, token_hash VARCHAR(64) NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, expires_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_api_tokens_account_id ON api_tokens (account_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_api_tokens_token_hash ON api_tokens (token_hash)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE api_tokens');
        $this->addSql('DROP TABLE accounts');
    }
}
