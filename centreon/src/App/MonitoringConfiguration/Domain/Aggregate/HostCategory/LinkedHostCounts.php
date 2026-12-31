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

namespace App\MonitoringConfiguration\Domain\Aggregate\HostCategory;

use Webmozart\Assert\Assert;

/**
 * The hosts linked to a host category, split by status. Host templates are not counted, nor a host whose
 * status is neither enabled nor disabled.
 */
final readonly class LinkedHostCounts
{
    public function __construct(
        public int $enabled = 0,
        public int $disabled = 0,
    ) {
        Assert::natural($enabled);
        Assert::natural($disabled);
    }
}
