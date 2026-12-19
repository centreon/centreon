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
 * How the line of a curve is coloured. A manual colour needs a colour; a random one may keep the last
 * manual colour, so that switching back to manual restores it.
 */
final readonly class CurveLineColor
{
    public function __construct(
        public CurveColorModeEnum $mode,
        public ?HexColor $color,
    ) {
        if ($mode === CurveColorModeEnum::Manual) {
            Assert::notNull($color, 'A manually coloured line needs a colour.');
        }
    }

    public static function manual(HexColor $color): self
    {
        return new self(CurveColorModeEnum::Manual, $color);
    }

    public static function random(?HexColor $keptColor = null): self
    {
        return new self(CurveColorModeEnum::Random, $keptColor);
    }

    public function isManual(): bool
    {
        return $this->mode === CurveColorModeEnum::Manual;
    }
}
