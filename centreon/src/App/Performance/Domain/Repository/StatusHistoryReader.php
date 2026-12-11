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

namespace App\Performance\Domain\Repository;

use App\Performance\Domain\Exception\TooManyStatusChangesException;
use App\Performance\Domain\Model\GraphService;
use App\Performance\Domain\Model\StatusHistory;
use App\Performance\Domain\Model\TimeWindow;

/**
 * Reads the status history of services. It does not check access: it is only ever given services found through
 * MetricCatalogRepository, which only finds those the user may see.
 */
interface StatusHistoryReader
{
    /** The most status changes one response holds, all services together: beyond it the request is refused. */
    public const MAX_CHANGES = 50000;

    /**
     * @param non-empty-list<GraphService> $services
     *
     * @throws TooManyStatusChangesException
     *
     * @return list<StatusHistory> one per service, in the order given
     */
    public function read(array $services, TimeWindow $window): array;
}
