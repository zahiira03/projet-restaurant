<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202031852 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les identifiants de connexion et conserve les utilisateurs historiques inactifs.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD email VARCHAR(254) DEFAULT NULL, ADD mot_de_passe_hache VARCHAR(255) DEFAULT NULL, ADD actif TINYINT DEFAULT 0 NOT NULL, ADD UNIQUE INDEX UNIQ_1D1C63B3E7927C74 (email)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP INDEX UNIQ_1D1C63B3E7927C74, DROP email, DROP mot_de_passe_hache, DROP actif');
    }
}
