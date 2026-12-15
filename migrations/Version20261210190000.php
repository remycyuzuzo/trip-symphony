<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add super administrators, revocable sessions, and one-time passwords';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE admin_user ADD super_admin TINYINT DEFAULT 0 NOT NULL, ADD session_version VARCHAR(32) DEFAULT NULL, ADD temporary_password_expires_at DATETIME DEFAULT NULL, ADD temporary_password_used TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // Clear temporary credentials before removing the restrictions on their use.
        $this->addSql('UPDATE admin_user SET password_hash = NULL, active = 0 WHERE temporary_password_expires_at IS NOT NULL');
        $this->addSql('ALTER TABLE admin_user DROP super_admin, DROP session_version, DROP temporary_password_expires_at, DROP temporary_password_used');
    }
}
