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

namespace App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryAlias;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryComment;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\NoValue;

/**
 * A partial update: every field left to {@see NoValue} is untouched, a null comment clears it.
 */
final readonly class PatchHostCategoryCommand
{
    /**
     * @param ActingUser $actor whose scope bounds the category lookup and the hosts
     * @param NoValue|ListChange<HostId> $hostIds
     * @param NoValue|ListChange<HostTemplateId> $hostTemplateIds
     */
    public function __construct(
        public HostCategoryId $id,
        public ActingUser $actor,
        public NoValue|HostCategoryName $name = new NoValue(),
        public NoValue|HostCategoryAlias $alias = new NoValue(),
        public NoValue|HostCategoryComment|null $comment = new NoValue(),
        public NoValue|bool $activated = new NoValue(),
        public NoValue|ListChange $hostIds = new NoValue(),
        public NoValue|ListChange $hostTemplateIds = new NoValue(),
    ) {
    }
}
