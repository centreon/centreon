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

use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceStatusEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class ServiceProblemTest extends TestCase
{
    #[DataProvider('handlings')]
    public function testAProblemIsHandledWhenAcknowledgedOrInDowntime(bool $isAcknowledged, bool $isInDowntime, bool $isHandled): void
    {
        $problem = new ServiceProblem('Disk', ServiceStatusEnum::Critical, $isAcknowledged, $isInDowntime);

        self::assertSame($isHandled, $problem->isHandled());
    }

    /**
     * @return iterable<string, array{bool, bool, bool}>
     */
    public static function handlings(): iterable
    {
        yield 'neither' => [false, false, false];

        yield 'acknowledged' => [true, false, true];

        yield 'in downtime' => [false, true, true];

        yield 'both' => [true, true, true];
    }

    public function testItRejectsAStatusThatIsNotAProblem(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ServiceProblem('Disk', ServiceStatusEnum::Ok, false, false);
    }

    public function testItRejectsAnEmptyName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ServiceProblem('', ServiceStatusEnum::Warning, false, false);
    }
}
