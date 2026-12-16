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

namespace App\MonitoringConfiguration\Domain\Aggregate\GraphCurve;

use Webmozart\Assert\Assert;

/**
 * The transparency of the filled area, in percent, up to 100 for an invisible area. There is no 0: the graphs read
 * it as no setting and fall back to their default.
 */
final readonly class Transparency
{
    public const MIN = 1;
    public const MAX = 100;
    public const DEFAULT = 80;

    public function __construct(
        public int $value,
    ) {
        Assert::range($value, self::MIN, self::MAX);
    }

    public static function default(): self
    {
        return new self(self::DEFAULT);
    }

    /**
     * The opacity of the area, from 0 (invisible) to 1 (opaque).
     */
    public function opacity(): float
    {
        return 1 - $this->value / 100;
    }
}
