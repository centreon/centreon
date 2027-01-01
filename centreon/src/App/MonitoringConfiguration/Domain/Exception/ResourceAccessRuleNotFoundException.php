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

namespace App\MonitoringConfiguration\Domain\Exception;

use App\Shared\Domain\Exception\AggregateNotFoundException;

final class ResourceAccessRuleNotFoundException extends AggregateNotFoundException
{
    /**
     * @param list<int> $ids
     */
    public function __construct(
        array $ids,
        string $criterion = 'resourceAccessRuleIds',
        string $message = 'One or more resource access rules do not exist or are not accessible.',
    ) {
        parent::__construct([$criterion => $ids], $message);
    }

    /**
     * Rules asked to leave a service group that does not show them.
     *
     * @param list<int> $ids
     */
    public static function notInServiceGroup(array $ids, string $criterion): self
    {
        return new self($ids, $criterion, 'One or more resource access rules are not in the service group.');
    }
}
