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

namespace App\Reporting\Domain\Repository\Criteria;

use App\Reporting\Domain\Model\Availability\AvailabilityStatusEnum;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Period\ArchiveWindow;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Aggregate\AggregateRootId;
use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use App\Shared\Domain\Repository\SortableCriteria;
use App\Shared\Domain\Repository\SortableCriteriaTrait;
use Webmozart\Assert\Assert;

/**
 * Lists the members of a report, the hosts of a host group or the services of a host or a service group, with what
 * the archive holds for each over a reporting period. Scoped to the acting user by construction: the members they
 * may not see are neither listed nor counted.
 */
final class AvailabilityMemberCriteria implements SortableCriteria, PaginableCriteria
{
    use PaginableCriteriaTrait;
    use SortableCriteriaTrait;
    public const SORT_NAME = 'name';
    public const SORT_HOST_NAME = 'host.name';
    public const SORT_AVAILABILITY = 'availability';
    public const SORT_TOTAL_ALERTS = 'total_alerts';

    private ?string $name = null;

    private function __construct(
        public readonly ResourceTypeEnum $type,
        private readonly ActingUser $actor,
        public readonly ArchiveWindow $window,
    ) {
    }

    public static function forActor(ResourceTypeEnum $type, ActingUser $actor, ArchiveWindow $window): self
    {
        return new self($type, $actor, $window);
    }

    /**
     * Only the members whose name holds this text.
     */
    public function withName(string $name): self
    {
        Assert::stringNotEmpty($name);

        $new = clone $this;
        $new->name = $name;

        return $new;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * The scope the members are restricted to: what the actor may access, as `$resolve` tells.
     *
     * @template T of AggregateRootId
     *
     * @param \Closure(ActingUser): AccessScope<T> $resolve
     *
     * @return AccessScope<T>
     */
    public function accessScope(\Closure $resolve): AccessScope
    {
        return $resolve($this->actor);
    }

    /**
     * The sortable fields: the name, the availability, that is the share of the known time spent up or OK, the time
     * spent in each status, which sorts as its percentage since every member reports on the same period, and the
     * alerts.
     *
     * @return array<string, string>
     */
    public function getFieldMapping(): array
    {
        $mapping = [self::SORT_NAME => 'name'];
        if ($this->type === ResourceTypeEnum::Service) {
            $mapping[self::SORT_HOST_NAME] = 'host_name';
        }
        $mapping[self::SORT_AVAILABILITY] = 'availability';
        foreach ($this->type->statuses() as $status) {
            $mapping[$status->value] = $status->value;
        }
        $mapping[self::SORT_TOTAL_ALERTS] = 'total_alerts';

        return $mapping;
    }

    /**
     * The status a sort field stands for, if any.
     */
    public static function statusOf(string $field): ?AvailabilityStatusEnum
    {
        return AvailabilityStatusEnum::tryFrom($field);
    }
}
