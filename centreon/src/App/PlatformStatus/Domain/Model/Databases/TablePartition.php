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

namespace App\PlatformStatus\Domain\Model\Databases;

use Webmozart\Assert\Assert;

/**
 * Holds a day of a table. Its sizes are in bytes, and its figures are the estimates of the database server.
 */
final readonly class TablePartition
{
    /**
     * @param \DateTimeImmutable|null $endsAt when the next one starts, null for the last one: it takes what no day does
     */
    public function __construct(
        public string $name,
        public ?\DateTimeImmutable $endsAt,
        public int $rowCount,
        public int $dataSize,
        public int $indexSize,
    ) {
        Assert::stringNotEmpty($name);
        Assert::allNatural([$rowCount, $dataSize, $indexSize]);
    }
}
