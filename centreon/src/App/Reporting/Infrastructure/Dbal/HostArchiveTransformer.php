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

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\Reporting\Domain\Model\Availability\ArchiveTotals;
use App\Reporting\Domain\Model\Availability\HostArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Resource\ReportedHost;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * @phpstan-import-type ArchiveRowTypeAlias from ArchiveTotalsTransformer
 * @phpstan-import-type ArchiveTotalsToTransformTypeAlias from ArchiveTotalsTransformer
 *
 * @implements TransformerInterface<ArchiveRowTypeAlias, HostArchive>
 */
final readonly class HostArchiveTransformer implements TransformerInterface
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
     * @param ArchiveRowTypeAlias $from the host as `host_id`, `host_name`, and its aggregates
     */
    public function transform(mixed $from): HostArchive
    {
        Assert::numeric($from['host_id'] ?? null);
        Assert::string($from['host_name'] ?? null);

        return new HostArchive(
            new ReportedHost(new HostId((int) $from['host_id']), $from['host_name']),
            $this->archiveTotalsTransformer->transform(['type' => ResourceTypeEnum::Host->value, 'row' => $from]),
        );
    }
}
