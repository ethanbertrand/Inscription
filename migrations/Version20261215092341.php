<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261215092341 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE les_parent CHANGE tel_fixe tel_fixe INT DEFAULT NULL, CHANGE tel_entreprise tel_entreprise INT DEFAULT NULL, CHANGE poste poste VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE les_parent CHANGE tel_fixe tel_fixe INT NOT NULL, CHANGE tel_entreprise tel_entreprise INT NOT NULL, CHANGE poste poste VARCHAR(255) NOT NULL');
    }
}
