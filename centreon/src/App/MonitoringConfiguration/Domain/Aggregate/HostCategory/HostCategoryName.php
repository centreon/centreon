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

use App\MonitoringConfiguration\Domain\Model\EngineConfigurationValue;
use Webmozart\Assert\Assert;

/**
 * Bounds follow the `hostcategories.hc_name` column.
 */
final readonly class HostCategoryName
{
    public const MIN_LENGTH = 1;
    public const MAX_LENGTH = 200;

    public function __construct(
        public string $value,
    ) {
        Assert::lengthBetween($value, self::MIN_LENGTH, self::MAX_LENGTH);
    }

    public static function fromUserInput(string $value): self
    {
        Assert::notRegex($value, EngineConfigurationValue::CONTROL_CHARACTERS_PATTERN, 'The host category name must not contain control characters.');

        return new self(self::normalize($value));
    }

    /**
     * As the legacy form: trailing backslashes dropped, trimmed, spaces turned into underscores.
     */
    public static function normalize(string $value): string
    {
        return str_replace(' ', '_', trim(rtrim($value, '\\')));
    }
}
