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

namespace Tests\App\Monitoring\Domain\Model\HostGroupHealth;

use App\Monitoring\Domain\Model\HostGroupHealth\ServiceStatusEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ServiceStatusEnumTest extends TestCase
{
    #[DataProvider('statuses')]
    public function testOnlyWarningCriticalAndUnknownAreProblems(ServiceStatusEnum $status, bool $isProblem): void
    {
        self::assertSame($isProblem, $status->isProblem());
    }

    /**
     * @return iterable<string, array{ServiceStatusEnum, bool}>
     */
    public static function statuses(): iterable
    {
        yield 'ok' => [ServiceStatusEnum::Ok, false];

        yield 'pending' => [ServiceStatusEnum::Pending, false];

        yield 'warning' => [ServiceStatusEnum::Warning, true];

        yield 'critical' => [ServiceStatusEnum::Critical, true];

        yield 'unknown' => [ServiceStatusEnum::Unknown, true];
    }
}
