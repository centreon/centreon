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

namespace App\Performance\Infrastructure\ApiPlatform\Resource\Data;

/**
 * How a curve is drawn, with the field names the @centreon/ui chart reads: those of the curve templates ("ds_").
 */
final readonly class PerformanceDataSourceOutput
{
    public function __construct(
        public ?string $dsColorLine,
        public ?string $dsColorArea,
        public bool $dsFilled,
        public bool $dsInvert,
        public bool $dsStack,
        public ?int $dsOrder,
        public int $dsTransparency,
        public ?string $dsLegend,
    ) {
    }
}
