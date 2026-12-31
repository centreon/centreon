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
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

final readonly class CreateHostCategoryCommand
{
    /**
     * @param ActingUser $actor whose scope bounds the hosts
     * @param Collection<HostId> $hostIds
     * @param Collection<HostTemplateId> $hostTemplateIds
     */
    public function __construct(
        public HostCategoryName $name,
        public HostCategoryAlias $alias,
        public ActingUser $actor,
        public ?HostCategoryComment $comment = null,
        public bool $activated = true,
        public Collection $hostIds = new Collection([], HostId::class),
        public Collection $hostTemplateIds = new Collection([], HostTemplateId::class),
    ) {
    }
}
