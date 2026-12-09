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

namespace App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup;

use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;

/**
 * @extends AggregateRoot<ServiceGroupId>
 */
final class ServiceGroup extends AggregateRoot
{
    /**
     * @param ?string $geoCoordinates as stored: a stored value may predate the coordinates rules
     * @param Collection<HostServicePair> $services the regular services on regular hosts
     * @param Collection<ServiceTemplatePair> $serviceTemplates
     */
    public function __construct(
        ?ServiceGroupId $id,
        public ServiceGroupName $name,
        public ?ServiceGroupAlias $alias = null,
        public ?string $geoCoordinates = null,
        public ?ServiceGroupComment $comment = null,
        public bool $isActivated = true,
        public Collection $services = new Collection([], HostServicePair::class),
        public Collection $serviceTemplates = new Collection([], ServiceTemplatePair::class),
    ) {
        parent::__construct($id);
    }

    /**
     * A new group, without id until it is stored. A pair given twice is kept once, at its first position.
     *
     * @param Collection<HostServicePair> $services
     * @param Collection<ServiceTemplatePair> $serviceTemplates
     */
    public static function create(
        ServiceGroupName $name,
        ServiceGroupAlias $alias,
        ?GeoCoordinates $geoCoordinates = null,
        ?ServiceGroupComment $comment = null,
        bool $isActivated = true,
        Collection $services = new Collection([], HostServicePair::class),
        Collection $serviceTemplates = new Collection([], ServiceTemplatePair::class),
    ): self {
        return new self(
            id: null,
            name: $name,
            alias: $alias,
            geoCoordinates: $geoCoordinates instanceof GeoCoordinates ? (string) $geoCoordinates : null,
            comment: $comment,
            isActivated: $isActivated,
            services: self::distinctServices($services),
            serviceTemplates: self::distinctServiceTemplates($serviceTemplates),
        );
    }

    /**
     * A new group, without id until it is stored, with every value and relation of this one under another name.
     */
    public function duplicate(ServiceGroupName $name): self
    {
        return new self(
            id: null,
            name: $name,
            alias: $this->alias,
            geoCoordinates: $this->geoCoordinates,
            comment: $this->comment,
            isActivated: $this->isActivated,
            services: $this->services,
            serviceTemplates: $this->serviceTemplates,
        );
    }

    public function rename(ServiceGroupName $name): void
    {
        $this->name = $name;
    }

    public function changeAlias(ServiceGroupAlias $alias): void
    {
        $this->alias = $alias;
    }

    public function changeGeoCoordinates(?GeoCoordinates $geoCoordinates): void
    {
        $this->geoCoordinates = $geoCoordinates instanceof GeoCoordinates ? (string) $geoCoordinates : null;
    }

    public function changeComment(?ServiceGroupComment $comment): void
    {
        $this->comment = $comment;
    }

    public function enable(): void
    {
        $this->isActivated = true;
    }

    public function disable(): void
    {
        $this->isActivated = false;
    }

    /**
     * A pair given twice is kept once, at its first position.
     *
     * @param Collection<HostServicePair> $services
     */
    public function replaceServices(Collection $services): void
    {
        $this->services = self::distinctServices($services);
    }

    /**
     * A pair given twice is kept once, at its first position.
     *
     * @param Collection<ServiceTemplatePair> $serviceTemplates
     */
    public function replaceServiceTemplates(Collection $serviceTemplates): void
    {
        $this->serviceTemplates = self::distinctServiceTemplates($serviceTemplates);
    }

    /**
     * @param Collection<HostServicePair> $services
     *
     * @return Collection<HostServicePair>
     */
    private static function distinctServices(Collection $services): Collection
    {
        $distinct = [];
        foreach ($services as $pair) {
            $distinct[$pair->hostId->value . '-' . $pair->serviceId->value] ??= $pair;
        }

        return new Collection(array_values($distinct), HostServicePair::class);
    }

    /**
     * @param Collection<ServiceTemplatePair> $serviceTemplates
     *
     * @return Collection<ServiceTemplatePair>
     */
    private static function distinctServiceTemplates(Collection $serviceTemplates): Collection
    {
        $distinct = [];
        foreach ($serviceTemplates as $pair) {
            $distinct[$pair->hostTemplateId->value . '-' . $pair->serviceTemplateId->value] ??= $pair;
        }

        return new Collection(array_values($distinct), ServiceTemplatePair::class);
    }
}
