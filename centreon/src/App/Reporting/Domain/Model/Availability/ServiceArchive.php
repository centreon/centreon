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

namespace App\Reporting\Domain\Model\Availability;

use App\Reporting\Domain\Model\Resource\ReportedService;
use Webmozart\Assert\Assert;

/**
 * What the archive holds for a service of a host over a reporting period.
 */
final readonly class ServiceArchive
{
    public function __construct(
        public ReportedService $service,
        public ArchiveTotals $archive,
    ) {
        Assert::same($archive->type, ResourceTypeEnum::Service);
    }
}
