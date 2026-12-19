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
use App\Reporting\Domain\Model\Availability\DailyArchive;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * @phpstan-import-type ArchiveTotalsToTransformTypeAlias from ArchiveTotalsTransformer
 *
 * @implements TransformerInterface<ArchiveTotalsToTransformTypeAlias, DailyArchive>
 */
final readonly class DailyArchiveTransformer implements TransformerInterface
{
    /**
     * @param TransformerInterface<ArchiveTotalsToTransformTypeAlias, ArchiveTotals> $archiveTotalsTransformer
     */
    public function __construct(
        #[Autowire(service: ArchiveTotalsTransformer::class)]
        private TransformerInterface $archiveTotalsTransformer,
    ) {
    }

    /**
     * @param ArchiveTotalsToTransformTypeAlias $from the day as `date_start`, `date_end`, and its aggregates
     */
    public function transform(mixed $from): DailyArchive
    {
        $row = $from['row'];
        Assert::numeric($row['date_start'] ?? null);
        Assert::numeric($row['date_end'] ?? null);

        return new DailyArchive((int) $row['date_start'], (int) $row['date_end'], $this->archiveTotalsTransformer->transform($from));
    }
}
