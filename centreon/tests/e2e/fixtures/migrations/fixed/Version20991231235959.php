<?php

declare(strict_types=1);

namespace Centreon\Migrations\Configuration;

use App\Upgrade\Infrastructure\Migration\DmlMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20991231235959 extends DmlMigration
{
    public function getDescription(): string
    {
        return 'E2E migration fixed after its failure';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO options (`key`, `value`) VALUES ('e2e_failing_migration', '1')");
    }

    public function revert(Schema $schema): void
    {
        $this->addSql("DELETE FROM options WHERE `key` = 'e2e_failing_migration'");
    }
}
