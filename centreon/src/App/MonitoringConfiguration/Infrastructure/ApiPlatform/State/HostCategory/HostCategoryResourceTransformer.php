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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory;

use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\HostCategory\HostCategoryResource;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * Own columns only: the hosts, host templates and host counts are set by {@see HostCategoryResourceBuilder}.
 *
 * @implements TransformerInterface<HostCategory, HostCategoryResource>
 */
final readonly class HostCategoryResourceTransformer implements TransformerInterface
{
    public function transform(mixed $from): HostCategoryResource
    {
        return new HostCategoryResource(
            id: $from->id()->value,
            name: $from->name->value,
            alias: $from->alias?->value,
            comment: $from->comment?->value,
            activated: $from->isActivated,
        );
    }
}
