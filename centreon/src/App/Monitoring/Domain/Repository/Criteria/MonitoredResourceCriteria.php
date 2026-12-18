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

namespace App\Monitoring\Domain\Repository\Criteria;

use App\MonitoringConfiguration\Domain\Repository\Criteria\ActorScopedCriteriaTrait;
use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use App\Shared\Domain\Repository\SortableCriteria;
use App\Shared\Domain\Repository\SortableCriteriaTrait;
use Webmozart\Assert\Assert;

/**
 * Narrows a listing of the hosts, or of the services, the engines monitor.
 */
final class MonitoredResourceCriteria implements PaginableCriteria, SortableCriteria
{
    use PaginableCriteriaTrait;
    use SortableCriteriaTrait;
    use ActorScopedCriteriaTrait;

    private ?string $name = null;

    /**
     * Matches the hosts whose name contains the value; the services whose host name or service name contains it.
     */
    public function withName(string $name): self
    {
        // notEmpty() relies on empty(), which would wrongly reject a legitimate value of "0"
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
     * Only the keys are read: they allowlist the sort fields of the API. The repository orders by name: the host
     * name, then for services the service name.
     *
     * @return array<string, string>
     */
    public function getFieldMapping(): array
    {
        return ['name' => 'h.name'];
    }
}
