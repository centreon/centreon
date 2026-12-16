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

namespace Tests\App\AiAssistance\Application\Command;

use App\AiAssistance\Application\Command\CorrelateAlertsCommand;
use App\AiAssistance\Application\Command\CorrelatedResource;
use PHPUnit\Framework\TestCase;

final class CorrelateAlertsCommandTest extends TestCase
{
    public function testTheBoundsOfTheResourceCountAreAccepted(): void
    {
        self::assertCount(2, (new CorrelateAlertsCommand($this->resources(2)))->resources);
        self::assertCount(50, (new CorrelateAlertsCommand($this->resources(50)))->resources);
    }

    public function testASingleResourceIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new CorrelateAlertsCommand($this->resources(1));
    }

    public function testMoreThanTheMaximumOfResourcesIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new CorrelateAlertsCommand($this->resources(51));
    }

    public function testAnItemThatIsNotACorrelatedResourceIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        // built by reflection: the constructor's type already refuses a stray object at static analysis
        new \ReflectionClass(CorrelateAlertsCommand::class)->newInstance([...$this->resources(1), new \stdClass()]);
    }

    /**
     * @return list<CorrelatedResource>
     */
    private function resources(int $count): array
    {
        return array_map(
            static fn (int $index): CorrelatedResource => new CorrelatedResource("Ping {$index}", 'service', 'CRITICAL'),
            range(1, $count),
        );
    }
}
