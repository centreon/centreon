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

namespace App\Upgrade\Application\Command;

use App\Shared\Application\Command\NonTransactionalCommand;
use App\Upgrade\Domain\Model\MigrationSet;

/**
 * Migrations manage their own transactions: a DdlMigration would implicitly commit the bus one.
 */
final readonly class MigrateCommand implements NonTransactionalCommand
{
    /**
     * @param MigrationSet|null $set null for the Centreon Web sets, also recording the platform version
     * @param bool $updateLockHeldByCaller for a module migrated by a module change, which already holds the update lock
     */
    public function __construct(
        public ?MigrationSet $set = null,
        public bool $updateLockHeldByCaller = false,
    ) {
    }
}
