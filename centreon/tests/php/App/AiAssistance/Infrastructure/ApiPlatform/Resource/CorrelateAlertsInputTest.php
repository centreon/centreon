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

namespace Tests\App\AiAssistance\Infrastructure\ApiPlatform\Resource;

use App\AiAssistance\Application\Command\CorrelateAlertsCommand;
use App\AiAssistance\Infrastructure\ApiPlatform\Resource\CorrelateAlertsInput;
use App\AiAssistance\Infrastructure\ApiPlatform\Resource\CorrelatedResourceInput;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class CorrelateAlertsInputTest extends TestCase
{
    public function testTheNumberOfResourcesIsLimited(): void
    {
        $resource = new CorrelatedResourceInput('Ping', 'service', 'CRITICAL');

        self::assertSame([], $this->refusedPaths(array_fill(0, CorrelateAlertsCommand::MIN_RESOURCES, $resource)));
        self::assertSame([], $this->refusedPaths(array_fill(0, CorrelateAlertsCommand::MAX_RESOURCES, $resource)));
        self::assertSame(['resources'], $this->refusedPaths([$resource]));
        self::assertSame(['resources'], $this->refusedPaths(array_fill(0, CorrelateAlertsCommand::MAX_RESOURCES + 1, $resource)));
    }

    public function testEachOfTheResourcesIsValidated(): void
    {
        $resources = [new CorrelatedResourceInput('Ping', 'service', 'CRITICAL'), new CorrelatedResourceInput('', 'service', 'CRITICAL')];

        self::assertSame(['resources[1].name'], $this->refusedPaths($resources));
    }

    /**
     * @param list<CorrelatedResourceInput> $resources
     *
     * @return list<string>
     */
    private function refusedPaths(array $resources): array
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        $paths = [];
        foreach ($validator->validate(new CorrelateAlertsInput($resources)) as $violation) {
            $paths[] = $violation->getPropertyPath();
        }

        return $paths;
    }
}
