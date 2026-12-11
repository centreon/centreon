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

namespace App\Performance\Domain\Repository\Criteria;

use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use Webmozart\Assert\Assert;

/**
 * What to look up among the graphed hosts, services and metrics. It is always built for an acting user,
 * whose resource ACL the repository applies: there is no unscoped variant, so a forgotten scoping cannot
 * expose every metric of the platform.
 *
 * Each with*() returns a narrowed copy; the filters set apply together.
 */
final class MetricCatalogCriteria implements PaginableCriteria
{
    use PaginableCriteriaTrait;

    /** Enough for every series of a chart, small enough to keep one query's IN list bounded. */
    public const MAX_IDS_PER_FILTER = 300;

    /** Hosts and services named at once, as a link does: each one is a condition of the query. */
    public const MAX_RESOURCE_NAMES = 50;

    /** @var list<int> */
    private array $hostIds = [];

    /** @var list<int> */
    private array $serviceIds = [];

    /** @var list<int> */
    private array $metricIds = [];

    /** @var list<int> */
    private array $hostGroupIds = [];

    /** @var list<int> */
    private array $serviceGroupIds = [];

    private ?string $hostName = null;

    private ?string $serviceName = null;

    private ?string $metricName = null;

    /** @var list<array{string, string|null}> exact host names, each with an exact service name or null for all */
    private array $resourceNames = [];

    private function __construct(
        public readonly ActingUser $actor,
    ) {
    }

    /**
     * The only way in: no filter yet, scoped to what the actor may see.
     */
    public static function forActor(ActingUser $actor): self
    {
        return new self($actor);
    }

    /**
     * @param list<int> $hostIds
     */
    public function withHostIds(array $hostIds): self
    {
        return $this->withIds('hostIds', $hostIds);
    }

    /**
     * @param list<int> $serviceIds ids of graphed services, see {@see \App\Performance\Domain\Model\GraphService}
     */
    public function withServiceIds(array $serviceIds): self
    {
        return $this->withIds('serviceIds', $serviceIds);
    }

    /**
     * @param list<int> $metricIds
     */
    public function withMetricIds(array $metricIds): self
    {
        return $this->withIds('metricIds', $metricIds);
    }

    /**
     * @param list<int> $hostGroupIds
     */
    public function withHostGroupIds(array $hostGroupIds): self
    {
        return $this->withIds('hostGroupIds', $hostGroupIds);
    }

    /**
     * @param list<int> $serviceGroupIds
     */
    public function withServiceGroupIds(array $serviceGroupIds): self
    {
        return $this->withIds('serviceGroupIds', $serviceGroupIds);
    }

    /**
     * Hosts whose name contains it, case aside.
     */
    public function withHostName(string $hostName): self
    {
        Assert::stringNotEmpty($hostName);
        $new = clone $this;
        $new->hostName = $hostName;

        return $new;
    }

    /**
     * Services whose name contains it, case aside.
     */
    public function withServiceName(string $serviceName): self
    {
        Assert::stringNotEmpty($serviceName);
        $new = clone $this;
        $new->serviceName = $serviceName;

        return $new;
    }

    /**
     * Metrics whose name contains it, case aside.
     */
    public function withMetricName(string $metricName): self
    {
        Assert::stringNotEmpty($metricName);
        $new = clone $this;
        $new->metricName = $metricName;

        return $new;
    }

    /**
     * Hosts and services named exactly, as a link names them: a host alone stands for every service of it.
     *
     * @param list<array{string, string|null}> $resourceNames host name, and service name or null
     */
    public function withResourceNames(array $resourceNames): self
    {
        Assert::notEmpty($resourceNames);
        Assert::maxCount($resourceNames, self::MAX_RESOURCE_NAMES);
        foreach ($resourceNames as [$hostName, $serviceName]) {
            Assert::stringNotEmpty($hostName);
            Assert::nullOrStringNotEmpty($serviceName);
        }
        $new = clone $this;
        $new->resourceNames = array_values(array_unique($resourceNames, SORT_REGULAR));

        return $new;
    }

    /**
     * @return list<array{string, string|null}>
     */
    public function getResourceNames(): array
    {
        return $this->resourceNames;
    }

    /**
     * @return list<int>
     */
    public function getHostIds(): array
    {
        return $this->hostIds;
    }

    /**
     * @return list<int>
     */
    public function getServiceIds(): array
    {
        return $this->serviceIds;
    }

    /**
     * @return list<int>
     */
    public function getMetricIds(): array
    {
        return $this->metricIds;
    }

    /**
     * @return list<int>
     */
    public function getHostGroupIds(): array
    {
        return $this->hostGroupIds;
    }

    /**
     * @return list<int>
     */
    public function getServiceGroupIds(): array
    {
        return $this->serviceGroupIds;
    }

    public function getHostName(): ?string
    {
        return $this->hostName;
    }

    public function getServiceName(): ?string
    {
        return $this->serviceName;
    }

    public function getMetricName(): ?string
    {
        return $this->metricName;
    }

    /**
     * @param 'hostIds'|'serviceIds'|'metricIds'|'hostGroupIds'|'serviceGroupIds' $property
     * @param list<int> $ids
     */
    private function withIds(string $property, array $ids): self
    {
        // An empty list would read as "no filter" and widen the lookup instead of narrowing it.
        Assert::notEmpty($ids);
        Assert::maxCount($ids, self::MAX_IDS_PER_FILTER);
        Assert::allPositiveInteger($ids);
        $new = clone $this;
        $new->{$property} = array_values(array_unique($ids));

        return $new;
    }
}
