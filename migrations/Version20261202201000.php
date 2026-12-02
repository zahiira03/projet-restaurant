<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202201000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute le motif et les observations et permet un comptage incomplet en brouillon.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE inventaire ADD motif VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE ligne_inventaire ADD observation VARCHAR(255) DEFAULT NULL, MODIFY quantite_physique NUMERIC(12, 3) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ligne_inventaire WHERE quantite_physique IS NULL') > 0, 'Des quantités non comptées seraient perdues.');
        $this->addSql('ALTER TABLE ligne_inventaire DROP observation, MODIFY quantite_physique NUMERIC(12, 3) NOT NULL');
        $this->addSql('ALTER TABLE inventaire DROP motif');
    }
}
