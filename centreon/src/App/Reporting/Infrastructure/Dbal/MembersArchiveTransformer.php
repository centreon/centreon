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
use App\Reporting\Domain\Model\Availability\MembersArchive;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * Reads the row {@see ArchiveSql::memberAverages()} selects.
 *
 * @phpstan-import-type ArchiveTotalsToTransformTypeAlias from ArchiveTotalsTransformer
 *
 * @implements TransformerInterface<ArchiveTotalsToTransformTypeAlias, MembersArchive>
 */
final readonly class MembersArchiveTransformer implements TransformerInterface
{
    /**
     * @param TransformerInterface<ArchiveTotalsToTransformTypeAlias, ArchiveTotals> $archiveTotalsTransformer
     */
    public function __construct(
        #[Autowire(service: ArchiveTotalsTransformer::class)]
        private TransformerInterface $archiveTotalsTransformer,
    ) {
    }

    public function transform(mixed $from): MembersArchive
    {
        $count = $from['row']['member_count'] ?? null;
        Assert::numeric($count, 'The members are counted, got %s.');

        return new MembersArchive((int) $count, $this->archiveTotalsTransformer->transform($from));
    }
}
