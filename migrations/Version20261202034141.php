<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202034141 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute le changement obligatoire du mot de passe pour les nouveaux employés.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD changement_mot_de_passe_requis TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP changement_mot_de_passe_requis');
    }
}
