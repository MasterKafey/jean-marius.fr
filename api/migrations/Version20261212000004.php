<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000004 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Messages de contact : empreinte du texte (doublons), index pour le volume sur 24 h.';
    }

    public function up(Schema $schema): void
    {
        // Colonne d'abord nullable, remplie pour les messages déjà reçus, puis
        // obligatoire. Même calcul que MessageFingerprint::of() : sha256 du texte
        // en minuscules, blancs réduits à une espace, bords coupés.
        $this->addSql('ALTER TABLE contact_messages ADD message_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql(<<<'SQL'
            UPDATE contact_messages
            SET message_hash = encode(sha256(convert_to(btrim(regexp_replace(lower(message), '\s+', ' ', 'g')), 'UTF8')), 'hex')
            SQL);
        $this->addSql('ALTER TABLE contact_messages ALTER message_hash SET NOT NULL');
        $this->addSql('CREATE INDEX idx_contact_messages_message_hash ON contact_messages (message_hash)');
        $this->addSql('CREATE INDEX idx_contact_messages_received_at ON contact_messages (received_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_contact_messages_received_at');
        $this->addSql('DROP INDEX idx_contact_messages_message_hash');
        $this->addSql('ALTER TABLE contact_messages DROP message_hash');
    }
}
