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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\ServiceChoice;

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceChoice\ServiceChoice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ServiceChoiceTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideEmptyNames(): iterable
    {
        yield 'service name' => ['', 'web'];

        yield 'host name' => ['HTTP', ''];
    }

    #[DataProvider('provideEmptyNames')]
    public function testItRejectsAnEmptyName(string $name, string $hostName): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ServiceChoice(new ServiceId(1), $name, new HostId(2), $hostName);
    }

    public function testItKeepsTheRawNamesIncludingTheLiteralZero(): void
    {
        // stringNotEmpty(), not notEmpty(): notEmpty() relies on empty(), which treats "0" as empty.
        $choice = new ServiceChoice(new ServiceId(1), '0', new HostId(2), ' a host ');

        self::assertSame(['0', ' a host '], [$choice->name, $choice->hostName]);
    }
}
