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

namespace App\Reporting\Domain\Model\Availability;

use Webmozart\Assert\Assert;

/**
 * What the archive holds for the members of a set over a reporting period, brought back to its average member: the
 * services of a host, the hosts of a host group, the services of a service group.
 */
final readonly class MembersArchive
{
    /**
     * @param int $count the members, archived or not
     * @param ArchiveTotals $average the average of the members' times, their alerts added up. Its undetermined time is
     *                               the average of the time of the period each member's archive does not account for,
     *                               not the archived one.
     */
    public function __construct(
        public int $count,
        public ArchiveTotals $average,
    ) {
        Assert::greaterThanEq($count, 0);
    }

    /**
     * A set without any member.
     */
    public static function none(ResourceTypeEnum $type): self
    {
        return new self(0, ArchiveTotals::none($type));
    }
}
