<?php

/*
 * Copyright 2005 - 2025 Centreon (https://www.centreon.com/)
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * https://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * For more information : contact@centreon.com
 *
 */

declare(strict_types=1);

namespace Centreon\Migrations\Configuration;

use App\Upgrade\Infrastructure\Migration\DmlMigration;
use Doctrine\DBAL\Schema\Schema;

/**
 * Not idempotent: a legacy script shipping the same decoding records this migration as executed.
 */
final class Version20261218170003 extends DmlMigration
{
    private const array COLUMNS = ['contact_pager', 'contact_address1', 'contact_address2', 'contact_address3', 'contact_address4', 'contact_address5', 'contact_address6'];

    public function getDescription(): string
    {
        return 'Decode the HTML entities the contact form stored in the pager and address values';
    }

    public function up(Schema $schema): void
    {
        // A single pass, "&amp;" decoded last: a value entered as "&lt;", stored as "&amp;lt;", is restored as "&lt;".
        $decode = static fn (string $column): string => sprintf(
            "`%1\$s` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`%1\$s`, '&quot;', '\"'), '&#039;', ''''), '&#34;', '\"'), '&#39;', ''''), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')",
            $column,
        );
        $encoded = static fn (string $column): string => sprintf("`%s` REGEXP '&(quot|#039|#34|#39|lt|gt|amp);'", $column);

        $this->addSql(sprintf(
            'UPDATE `contact` SET %s WHERE %s',
            implode(', ', array_map($decode, self::COLUMNS)),
            implode(' OR ', array_map($encoded, self::COLUMNS)),
        ));
    }

    public function revert(Schema $schema): void
    {
        $this->write('The decoded contact values stay: encoding them again would break the URLs passed to the notification commands');
    }
}
