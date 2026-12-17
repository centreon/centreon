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

namespace App\Monitoring\Infrastructure\Validator;

use App\Monitoring\Domain\Exception\MonitoredGroupNotFoundException;
use App\Monitoring\Domain\Model\Resource\MonitoredGroupTypeEnum;
use Symfony\Component\Validator\Constraint;

/**
 * Every host group, service group or poller of the list must be visible to the user and hold at least one enabled
 * resource the user may see.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class AccessibleMonitoredGroups extends Constraint
{
    public string $message;

    /**
     * @param string[]|null $groups
     */
    public function __construct(
        public MonitoredGroupTypeEnum $groupType,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(groups: $groups, payload: $payload);
        $this->message = MonitoredGroupNotFoundException::messageFor($groupType);
    }
}
