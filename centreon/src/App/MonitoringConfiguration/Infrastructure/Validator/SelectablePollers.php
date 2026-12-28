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

namespace App\MonitoringConfiguration\Infrastructure\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Pollers the user can access and, for a new agent configuration, linked to no other one.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class SelectablePollers extends Constraint
{
    public string $message = 'One or more pollers do not exist or are not accessible.';

    public string $linkedMessage = 'One or more pollers are already linked to another agent configuration.';

    public function __construct(
        public readonly bool $mustBeFree = false,
    ) {
        parent::__construct();
    }
}
