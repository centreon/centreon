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

final class ContactGroupCriteria implements PaginableCriteria
{
    use PaginableCriteriaTrait;
    use ActorScopedCriteriaTrait;
    public const OPERATOR_LIKE = 'lk';
    public const ALLOWED_OPERATORS = [self::OPERATOR_LIKE];

    /** @var list<string> */
    private array $names = [];

    private bool $excludeLdap = false;

    public function withName(string $name): self
    {
        // stringNotEmpty (not notEmpty) so a legitimate name of "0" is not wrongly rejected.
        Assert::stringNotEmpty($name);

        $names = $this->names;
        $names[] = $name;

        $new = clone $this;
        $new->names = array_values(array_unique($names));

        return $new;
    }

    /**
     * @return list<string>
     */
    public function getNames(): array
    {
        return $this->names;
    }

    public function withExcludeLdap(bool $exclude): self
    {
        $new = clone $this;
        $new->excludeLdap = $exclude;

        return $new;
    }

    public function excludeLdap(): bool
    {
        return $this->excludeLdap;
    }
}
