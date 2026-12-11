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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup;

use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupResource;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * Own columns only: the relations are named by {@see ServiceGroupResourceBuilder}.
 *
 * @implements TransformerInterface<ServiceGroup, ServiceGroupResource>
 */
final readonly class ServiceGroupResourceTransformer implements TransformerInterface
{
    public function transform(mixed $from): ServiceGroupResource
    {
        return new ServiceGroupResource(
            id: $from->id()->value,
            name: $from->name->value,
            alias: $from->alias?->value,
            geoCoords: $from->geoCoordinates instanceof GeoCoordinates ? (string) $from->geoCoordinates : null,
            comment: $from->comment?->value,
            activated: $from->isActivated,
        );
    }
}
