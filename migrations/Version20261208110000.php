<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add independent random public identifiers to user profiles';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD public_id VARCHAR(24) DEFAULT NULL');

        foreach ($this->connection->iterateAssociative('SELECT id FROM user') as $user) {
            $this->addSql('UPDATE user SET public_id = :publicId WHERE id = :id', [
                'publicId' => bin2hex(random_bytes(12)),
                'id' => $user['id'],
            ]);
        }

        $this->addSql('ALTER TABLE user MODIFY public_id VARCHAR(24) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_USER_PUBLIC_ID ON user (public_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_USER_PUBLIC_ID ON user');
        $this->addSql('ALTER TABLE user DROP public_id');
    }
}
