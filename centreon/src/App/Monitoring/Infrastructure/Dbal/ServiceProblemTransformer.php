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

namespace App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblemStatusEnum;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * Builds a service in problem from its row of the real-time `resources` table.
 *
 * @phpstan-type ServiceProblemRowTypeAlias = array{
 *     name: string,
 *     status: int|string,
 *     acknowledged: int|string,
 *     in_downtime: int|string,
 * }
 *
 * @implements TransformerInterface<ServiceProblemRowTypeAlias, ServiceProblem>
 */
final readonly class ServiceProblemTransformer implements TransformerInterface
{
    /**
     * The service statuses of the `resources` table that are problems, by storage code.
     */
    public const PROBLEM_STATUSES = [
        1 => ServiceProblemStatusEnum::Warning,
        2 => ServiceProblemStatusEnum::Critical,
        3 => ServiceProblemStatusEnum::Unknown,
    ];

    public function transform(mixed $from): ServiceProblem
    {
        return new ServiceProblem(
            name: $from['name'],
            status: self::PROBLEM_STATUSES[(int) $from['status']] ?? throw new \UnexpectedValueException(
                sprintf('The service status %s is not a problem.', $from['status'])
            ),
            isAcknowledged: (int) $from['acknowledged'] === 1,
            isInDowntime: (int) $from['in_downtime'] === 1,
        );
    }
}
