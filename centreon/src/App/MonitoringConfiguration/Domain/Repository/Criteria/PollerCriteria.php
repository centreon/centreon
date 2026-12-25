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

use App\Security\Domain\Repository\ActorScopedCriteriaTrait;
use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use Webmozart\Assert\Assert;

final class PollerCriteria implements PaginableCriteria
{
    use PaginableCriteriaTrait;
    use ActorScopedCriteriaTrait;

    private ?string $name = null;

    private bool $excludeUnknownCentral = false;

    private bool $activeOnly = false;

    public function withName(string $name): self
    {
        // notEmpty() relies on empty(), which would wrongly reject a legitimate name of "0"
        Assert::stringNotEmpty($name);

        $new = clone $this;
        $new->name = $name;

        return $new;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function withExcludeUnknownCentral(bool $exclude): self
    {
        $new = clone $this;
        $new->excludeUnknownCentral = $exclude;

        return $new;
    }

    public function excludeUnknownCentral(): bool
    {
        return $this->excludeUnknownCentral;
    }

    public function withActiveOnly(bool $activeOnly): self
    {
        $new = clone $this;
        $new->activeOnly = $activeOnly;

        return $new;
    }

    public function isActiveOnly(): bool
    {
        return $this->activeOnly;
    }
}
