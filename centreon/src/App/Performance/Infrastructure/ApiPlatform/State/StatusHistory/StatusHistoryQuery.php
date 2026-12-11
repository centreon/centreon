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

namespace App\Performance\Infrastructure\ApiPlatform\State\StatusHistory;

use App\Performance\Domain\Repository\Criteria\MetricCatalogCriteria;
use App\Performance\Infrastructure\ApiPlatform\State\QueryTimeWindow;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The query string of a status history request, as received: every value is checked here before any is used. The
 * properties are mixed on purpose, so that a value of the wrong type is a 422 on its field rather than a TypeError.
 */
final class StatusHistoryQuery
{
    public function __construct(
        #[Assert\NotNull(message: 'At least one service is required.')]
        #[Assert\Type('array', message: 'The services must be sent as performance_service_id[]=…')]
        #[Assert\Count(
            min: 1,
            max: MetricCatalogCriteria::MAX_IDS_PER_FILTER,
            minMessage: 'At least one service is required.',
            maxMessage: 'At most {{ limit }} services can be asked for at once.',
        )]
        #[Assert\All([
            new Assert\Type('string'),
            new Assert\Regex('/^[1-9]\d{0,9}$/', message: 'A service id must be a positive integer.'),
        ])]
        public mixed $performanceServiceId,
        #[Assert\NotBlank(message: 'The start of the time window is required.')]
        #[Assert\Type('string')]
        #[Assert\Regex(QueryTimeWindow::DATE_TIME_PATTERN, message: 'The start must be an ISO 8601 date and time.')]
        public mixed $start,
        #[Assert\NotBlank(message: 'The end of the time window is required.')]
        #[Assert\Type('string')]
        #[Assert\Regex(QueryTimeWindow::DATE_TIME_PATTERN, message: 'The end must be an ISO 8601 date and time.')]
        public mixed $end,
    ) {
    }
}
