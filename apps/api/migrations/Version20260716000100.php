<?php

/**
 * Report processing claim migration.
 *
 * Adds the UUID token used to fence concurrent worker processing attempts.
 *
 * @category Migration
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260716000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the fenced worker processing claim token to reports.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE report ADD COLUMN IF NOT EXISTS processing_claim_token UUID DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE report DROP COLUMN IF EXISTS processing_claim_token');
    }
}
