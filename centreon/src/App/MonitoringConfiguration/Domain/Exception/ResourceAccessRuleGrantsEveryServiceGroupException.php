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

use App\Shared\Domain\Exception\AggregateConflictException;

/**
 * A rule giving access to every service group gives it to each one whatever the group says: only the rule can stop it.
 */
final class ResourceAccessRuleGrantsEveryServiceGroupException extends AggregateConflictException
{
    /**
     * @param list<int> $ruleIds
     */
    public function __construct(array $ruleIds, string $criterion = 'resourceAccessRuleIds')
    {
        parent::__construct(
            [$criterion => $ruleIds],
            'A resource access rule giving access to every service group cannot be taken from one: change the rule itself.',
        );
    }
}
