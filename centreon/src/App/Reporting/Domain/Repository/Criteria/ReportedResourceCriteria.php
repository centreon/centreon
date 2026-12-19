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

use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Aggregate\AggregateRootId;
use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use Webmozart\Assert\Assert;

/**
 * Lists the resources a report may be asked for, by name. Scoped to the acting user by construction.
 */
final class ReportedResourceCriteria implements PaginableCriteria
{
    use PaginableCriteriaTrait;

    private ?string $name = null;

    private function __construct(
        private readonly ActingUser $actor,
    ) {
    }

    public static function forActor(ActingUser $actor): self
    {
        return new self($actor);
    }

    /**
     * Only the resources whose name holds this text.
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
}
