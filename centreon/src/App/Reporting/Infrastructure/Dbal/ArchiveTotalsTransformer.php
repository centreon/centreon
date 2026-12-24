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

namespace App\Reporting\Infrastructure\Dbal;

use App\Reporting\Domain\Model\Availability\ArchiveTotals;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Shared\Infrastructure\TransformerInterface;
use Webmozart\Assert\Assert;

/**
 * Reads the aggregates {@see ArchiveSql::aggregates()} selects: a column per status, and one per known status's
 * alerts. The type is the value of a {@see ResourceTypeEnum}.
 *
 * @phpstan-type ArchiveRowTypeAlias = array<string, int|float|string|null>
 * @phpstan-type ArchiveTotalsToTransformTypeAlias = array{type: string, row: array<string, int|float|string|null>}
 *
 * @implements TransformerInterface<ArchiveTotalsToTransformTypeAlias, ArchiveTotals>
 */
final readonly class ArchiveTotalsTransformer implements TransformerInterface
{
    public function transform(mixed $from): ArchiveTotals
    {
        $type = ResourceTypeEnum::from($from['type']);
        $row = $from['row'];
        $durations = [];
        $alerts = [];
        foreach ($type->statuses() as $status) {
            $duration = $row[$status->value] ?? 0;
            Assert::numeric($duration, 'The archived time of a status is a number, got %s.');
            $durations[$status->value] = (float) $duration;
            if ($status->isKnown()) {
                $count = $row[$status->value . '_alerts'] ?? 0;
                Assert::numeric($count, 'The archived alerts of a status are a number, got %s.');
                $alerts[$status->value] = (int) $count;
            }
        }

        return ArchiveTotals::of($type, $durations, $alerts);
    }
}
