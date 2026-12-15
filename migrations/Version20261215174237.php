<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261215174237 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE follow DROP FOREIGN KEY `FK_68344470FB8E54CD`');
        $this->addSql('ALTER TABLE follow ADD pending_reopen TINYINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE follow ADD CONSTRAINT FK_68344470FB8E54CD FOREIGN KEY (wishlist_id) REFERENCES wishlist (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE wishlist ADD archived TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE follow DROP FOREIGN KEY FK_68344470FB8E54CD');
        $this->addSql('ALTER TABLE follow DROP pending_reopen');
        $this->addSql('ALTER TABLE follow ADD CONSTRAINT `FK_68344470FB8E54CD` FOREIGN KEY (wishlist_id) REFERENCES wishlist (id) ON UPDATE NO ACTION ON DELETE NO ACTION');
        $this->addSql('ALTER TABLE wishlist DROP archived');
    }
}
