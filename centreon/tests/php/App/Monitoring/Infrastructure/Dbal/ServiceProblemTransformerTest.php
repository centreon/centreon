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

namespace Tests\App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblemStatusEnum;
use App\Monitoring\Infrastructure\Dbal\ServiceProblemTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ServiceProblemTransformerTest extends TestCase
{
    #[DataProvider('statuses')]
    public function testItMapsTheStoredProblemStatus(int|string $stored, ServiceProblemStatusEnum $status): void
    {
        $problem = (new ServiceProblemTransformer())->transform(['name' => 'Disk', 'status' => $stored, 'acknowledged' => '1', 'in_downtime' => 0]);

        self::assertEquals(new ServiceProblem('Disk', $status, isAcknowledged: true, isInDowntime: false), $problem);
    }

    /**
     * @return iterable<string, array{int|string, ServiceProblemStatusEnum}>
     */
    public static function statuses(): iterable
    {
        yield 'warning' => [1, ServiceProblemStatusEnum::Warning];

        yield 'critical as a string' => ['2', ServiceProblemStatusEnum::Critical];

        yield 'unknown' => [3, ServiceProblemStatusEnum::Unknown];
    }

    public function testItRefusesAStatusThatIsNotAProblem(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        (new ServiceProblemTransformer())->transform(['name' => 'Disk', 'status' => 0, 'acknowledged' => 0, 'in_downtime' => 0]);
    }
}
