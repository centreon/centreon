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

namespace App\MonitoringConfiguration\Domain\Aggregate\HostCategory;

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;

/**
 * A `hostcategories` row without a level: a row carrying one is a host severity.
 *
 * @extends AggregateRoot<HostCategoryId>
 */
final class HostCategory extends AggregateRoot
{
    /**
     * @param Collection<HostId> $hostIds
     * @param Collection<HostTemplateId> $hostTemplateIds
     */
    public function __construct(
        ?HostCategoryId $id,
        public readonly HostCategoryName $name,
        public readonly ?HostCategoryAlias $alias = null,
        public readonly ?HostCategoryComment $comment = null,
        public readonly bool $isActivated = true,
        public readonly Collection $hostIds = new Collection([], HostId::class),
        public readonly Collection $hostTemplateIds = new Collection([], HostTemplateId::class),
    ) {
        parent::__construct($id);
    }
}
