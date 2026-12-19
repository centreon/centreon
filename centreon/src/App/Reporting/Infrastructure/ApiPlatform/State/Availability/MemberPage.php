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

namespace App\Reporting\Infrastructure\ApiPlatform\State\Availability;

use ApiPlatform\State\Pagination\TraversablePaginator;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Paginator;

/**
 * Answers the members of a listing as API Platform pages them.
 */
final class MemberPage
{
    /**
     * @template TMember of object
     * @template TOutput of object
     *
     * @param Collection<TMember>|Paginator<TMember> $members
     * @param \Closure(TMember): TOutput $transform
     *
     * @return list<TOutput>|TraversablePaginator<TOutput>
     */
    public static function of(Collection|Paginator $members, \Closure $transform): array|TraversablePaginator
    {
        $outputs = [];
        foreach ($members as $member) {
            $outputs[] = $transform($member);
        }

        if (! $members instanceof Paginator) {
            return $outputs;
        }

        return new TraversablePaginator(
            new \ArrayIterator($outputs),
            $members->getCurrentPage(),
            $members->getItemsPerPage(),
            $members->getTotalItems(),
        );
    }
}
