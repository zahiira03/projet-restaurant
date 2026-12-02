<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202135806 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute le seuil de réapprovisionnement facultatif aux articles de stock.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article_stock ADD seuil_reapprovisionnement NUMERIC(12, 3) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article_stock DROP seuil_reapprovisionnement');
    }
}
