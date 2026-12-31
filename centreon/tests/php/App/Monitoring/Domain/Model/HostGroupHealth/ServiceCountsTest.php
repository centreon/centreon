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

use App\Monitoring\Domain\Model\HostGroupHealth\ProblemCount;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceCounts;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class ServiceCountsTest extends TestCase
{
    public function testItCountsProblemsHandledOrNotAndTotalsEveryStatus(): void
    {
        $counts = new ServiceCounts(
            okCount: 10,
            pending: 1,
            warning: new ProblemCount(unhandled: 2, handled: 1),
            critical: new ProblemCount(unhandled: 1, handled: 3),
            unknown: new ProblemCount(unhandled: 0, handled: 1),
        );

        self::assertSame(8, $counts->problems());
        self::assertSame(19, $counts->total());
    }

    public function testNoneCountsNothing(): void
    {
        self::assertSame(0, ServiceCounts::none()->total());
    }

    public function testItRejectsANegativeOkCount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ServiceCounts(okCount: -1, pending: 0, warning: ProblemCount::none(), critical: ProblemCount::none(), unknown: ProblemCount::none());
    }

    public function testItRejectsANegativePendingCount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ServiceCounts(okCount: 0, pending: -1, warning: ProblemCount::none(), critical: ProblemCount::none(), unknown: ProblemCount::none());
    }
}
