<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create timesheet employees and timesheet requests';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE timesheet_employee (id INT AUTO_INCREMENT NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, email VARCHAR(180) NOT NULL, position VARCHAR(120) DEFAULT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_CF42D424E7927C74 (email), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE timesheet_request (id INT AUTO_INCREMENT NOT NULL, employee_id INT NOT NULL, token_hash VARCHAR(64) NOT NULL, period_start DATE NOT NULL COMMENT \'(DC2Type:date_immutable)\', period_end DATE NOT NULL COMMENT \'(DC2Type:date_immutable)\', message LONGTEXT DEFAULT NULL, sent_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', expires_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', submitted_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', entries JSON NOT NULL, comment LONGTEXT DEFAULT NULL, UNIQUE INDEX UNIQ_34B89153B3BC57DA (token_hash), INDEX IDX_34B891538C03F15C (employee_id), INDEX IDX_TIMESHEET_REQUEST_SENT (sent_at), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE timesheet_request ADD CONSTRAINT FK_34B891538C03F15C FOREIGN KEY (employee_id) REFERENCES timesheet_employee (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE timesheet_request DROP FOREIGN KEY FK_34B891538C03F15C');
        $this->addSql('DROP TABLE timesheet_request');
        $this->addSql('DROP TABLE timesheet_employee');
    }
}
