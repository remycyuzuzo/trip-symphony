<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208224058 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the website content, organization, and admin tables.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE admin_user (full_name VARCHAR(100) NOT NULL, email VARCHAR(180) DEFAULT NULL, password_hash VARCHAR(255) DEFAULT NULL, active TINYINT NOT NULL, id INT AUTO_INCREMENT NOT NULL, legacy_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_AD8A54A9E7927C74 (email), UNIQUE INDEX UNIQ_AD8A54A9184998FC (legacy_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE article (title VARCHAR(1000) NOT NULL, description VARCHAR(2000) NOT NULL, body MEDIUMTEXT NOT NULL, thumbnail VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, type VARCHAR(20) NOT NULL, status VARCHAR(16) NOT NULL, id INT AUTO_INCREMENT NOT NULL, legacy_id INT DEFAULT NULL, author_id INT NOT NULL, UNIQUE INDEX UNIQ_23A0E66184998FC (legacy_id), INDEX IDX_23A0E66F675F31B (author_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE board_member (first_name VARCHAR(42) NOT NULL, last_name VARCHAR(42) NOT NULL, position VARCHAR(48) NOT NULL, status VARCHAR(12) NOT NULL, id INT AUTO_INCREMENT NOT NULL, legacy_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_DCFABEDF184998FC (legacy_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE contact_message (sender_name VARCHAR(70) NOT NULL, sender_email VARCHAR(180) NOT NULL, subject VARCHAR(150) NOT NULL, body LONGTEXT NOT NULL, country VARCHAR(50) NOT NULL, received_at DATETIME NOT NULL, id INT AUTO_INCREMENT NOT NULL, legacy_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_2C9211FE184998FC (legacy_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE project (title VARCHAR(100) NOT NULL, subtitle VARCHAR(570) NOT NULL, body LONGTEXT NOT NULL, thumbnail VARCHAR(255) DEFAULT NULL, slug VARCHAR(180) NOT NULL, started_at DATETIME DEFAULT NULL, legacy_status VARCHAR(20) DEFAULT NULL, published TINYINT NOT NULL, id INT AUTO_INCREMENT NOT NULL, legacy_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_2FB3D0EE989D9B62 (slug), UNIQUE INDEX UNIQ_2FB3D0EE184998FC (legacy_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE staff_email (address VARCHAR(90) NOT NULL, id INT AUTO_INCREMENT NOT NULL, legacy_id INT DEFAULT NULL, staff_member_id INT NOT NULL, UNIQUE INDEX UNIQ_9A77D4B3184998FC (legacy_id), INDEX IDX_9A77D4B344DB03B1 (staff_member_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE staff_member (first_name VARCHAR(50) NOT NULL, last_name VARCHAR(50) NOT NULL, bio VARCHAR(400) NOT NULL, photo VARCHAR(255) DEFAULT NULL, status VARCHAR(10) NOT NULL, id INT AUTO_INCREMENT NOT NULL, legacy_id INT DEFAULT NULL, position_id INT NOT NULL, UNIQUE INDEX UNIQ_759948C3184998FC (legacy_id), INDEX IDX_759948C3DD842E46 (position_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE staff_phone (number VARCHAR(30) NOT NULL, id INT AUTO_INCREMENT NOT NULL, legacy_id INT DEFAULT NULL, staff_member_id INT NOT NULL, UNIQUE INDEX UNIQ_39AA3F1A184998FC (legacy_id), INDEX IDX_39AA3F1A44DB03B1 (staff_member_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE staff_position (title VARCHAR(50) NOT NULL, max_headcount INT NOT NULL, id INT AUTO_INCREMENT NOT NULL, legacy_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_6472445B184998FC (legacy_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE article ADD CONSTRAINT FK_23A0E66F675F31B FOREIGN KEY (author_id) REFERENCES admin_user (id)');
        $this->addSql('ALTER TABLE staff_email ADD CONSTRAINT FK_9A77D4B344DB03B1 FOREIGN KEY (staff_member_id) REFERENCES staff_member (id)');
        $this->addSql('ALTER TABLE staff_member ADD CONSTRAINT FK_759948C3DD842E46 FOREIGN KEY (position_id) REFERENCES staff_position (id)');
        $this->addSql('ALTER TABLE staff_phone ADD CONSTRAINT FK_39AA3F1A44DB03B1 FOREIGN KEY (staff_member_id) REFERENCES staff_member (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article DROP FOREIGN KEY FK_23A0E66F675F31B');
        $this->addSql('ALTER TABLE staff_email DROP FOREIGN KEY FK_9A77D4B344DB03B1');
        $this->addSql('ALTER TABLE staff_member DROP FOREIGN KEY FK_759948C3DD842E46');
        $this->addSql('ALTER TABLE staff_phone DROP FOREIGN KEY FK_39AA3F1A44DB03B1');
        $this->addSql('DROP TABLE admin_user');
        $this->addSql('DROP TABLE article');
        $this->addSql('DROP TABLE board_member');
        $this->addSql('DROP TABLE contact_message');
        $this->addSql('DROP TABLE project');
        $this->addSql('DROP TABLE staff_email');
        $this->addSql('DROP TABLE staff_member');
        $this->addSql('DROP TABLE staff_phone');
        $this->addSql('DROP TABLE staff_position');
    }
}
