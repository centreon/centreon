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

namespace App\MonitoringConfiguration\Domain\Repository\Criteria;

use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\Security\Domain\Repository\ActorScopedCriteriaTrait;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use Webmozart\Assert\Assert;

final class ServiceChoiceCriteria implements PaginableCriteria
{
    use PaginableCriteriaTrait;
    use ActorScopedCriteriaTrait;

    private ?string $hostOrServiceName = null;

    /** @var ?Collection<ServiceId> */
    private ?Collection $serviceIds = null;

    /**
     * Matches the services whose name, or whose host's name, contains the given value.
     */
    public function withHostOrServiceName(string $value): self
    {
        // notEmpty() relies on empty(), which would wrongly reject a legitimate name of "0"
        Assert::stringNotEmpty($value);

        $new = clone $this;
        $new->hostOrServiceName = $value;

        return $new;
    }

    public function getHostOrServiceName(): ?string
    {
        return $this->hostOrServiceName;
    }

    /**
     * @param Collection<ServiceId> $serviceIds
     */
    public function withServiceIds(Collection $serviceIds): self
    {
        $new = clone $this;
        $new->serviceIds = $serviceIds;

        return $new;
    }

    /**
     * @return ?Collection<ServiceId>
     */
    public function getServiceIds(): ?Collection
    {
        return $this->serviceIds;
    }
}
