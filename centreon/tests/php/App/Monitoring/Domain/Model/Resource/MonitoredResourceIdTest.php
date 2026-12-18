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

namespace Tests\App\Monitoring\Domain\Model\Resource;

use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MonitoredResourceIdTest extends TestCase
{
    public function testAHostIsIdentifiedByItsHostIdAlone(): void
    {
        $id = new MonitoredResourceId(12);

        self::assertSame(12, $id->hostId);
        self::assertNull($id->serviceId);
        self::assertTrue($id->isHost());
    }

    public function testAServiceIsIdentifiedByItsHostIdAndItsServiceId(): void
    {
        $id = new MonitoredResourceId(12, 34);

        self::assertSame(12, $id->hostId);
        self::assertSame(34, $id->serviceId);
        self::assertFalse($id->isHost());
    }

    /**
     * @return iterable<string, array{int, int|null}>
     */
    public static function provideInvalidIds(): iterable
    {
        yield 'zero host id' => [0, null];

        yield 'negative host id' => [-1, null];

        yield 'zero service id' => [12, 0];

        yield 'negative service id' => [12, -3];
    }

    #[DataProvider('provideInvalidIds')]
    public function testItRejectsAnIdThatIsNotPositive(int $hostId, ?int $serviceId): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MonitoredResourceId($hostId, $serviceId);
    }
}
