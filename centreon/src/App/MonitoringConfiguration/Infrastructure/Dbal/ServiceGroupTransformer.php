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

namespace App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupComment;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * An empty alias, comment or coordinates column reads as unset.
 *
 * @phpstan-import-type RowTypeAlias from DbalServiceGroupRepository
 *
 * @implements TransformerInterface<RowTypeAlias,ServiceGroup>
 */
final readonly class ServiceGroupTransformer implements TransformerInterface
{
    /**
     * @param RowTypeAlias $from
     */
    public function transform(mixed $from): ServiceGroup
    {
        $alias = $this->nullIfEmpty($from['sg_alias'] ?? null);
        $comment = $this->nullIfEmpty($from['sg_comment'] ?? null);
        $geoCoordinates = $this->nullIfEmpty($from['geo_coords'] ?? null);

        return new ServiceGroup(
            id: new ServiceGroupId($from['sg_id']),
            name: new ServiceGroupName($from['sg_name']),
            alias: $alias !== null ? new ServiceGroupAlias($alias) : null,
            geoCoordinates: $geoCoordinates !== null ? GeoCoordinates::fromString($geoCoordinates) : null,
            comment: $comment !== null ? new ServiceGroupComment($comment) : null,
            isActivated: ($from['sg_activate'] ?? '1') === '1',
            services: new Collection(
                array_map(
                    static fn (array $row): HostServicePair => new HostServicePair(new HostId($row['host_id']), new ServiceId($row['service_id'])),
                    $from['services'] ?? [],
                ),
                HostServicePair::class,
            ),
            serviceTemplates: new Collection(
                array_map(
                    static fn (array $row): ServiceTemplatePair => new ServiceTemplatePair(
                        new HostTemplateId($row['host_id']),
                        new ServiceTemplateId($row['service_id']),
                    ),
                    $from['service_templates'] ?? [],
                ),
                ServiceTemplatePair::class,
            ),
        );
    }

    private function nullIfEmpty(?string $value): ?string
    {
        return ($value ?? '') !== '' ? $value : null;
    }
}
