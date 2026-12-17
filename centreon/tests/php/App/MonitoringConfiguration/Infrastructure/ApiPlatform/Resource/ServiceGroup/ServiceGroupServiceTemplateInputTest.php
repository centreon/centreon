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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup;

use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupServiceTemplateInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class ServiceGroupServiceTemplateInputTest extends TestCase
{
    public function testAPairOfPositiveIdsIsAccepted(): void
    {
        self::assertSame([], $this->refusedPaths(new ServiceGroupServiceTemplateInput(1, 2)));
    }

    /**
     * @return iterable<string, array{ServiceGroupServiceTemplateInput, list<string>}>
     */
    public static function provideRefusedPairs(): iterable
    {
        yield 'no host template' => [new ServiceGroupServiceTemplateInput(serviceTemplateId: 2), ['hostTemplateId']];

        yield 'no service template' => [new ServiceGroupServiceTemplateInput(hostTemplateId: 1), ['serviceTemplateId']];

        yield 'no id at all' => [new ServiceGroupServiceTemplateInput(), ['hostTemplateId', 'serviceTemplateId']];

        yield 'a host template id of zero' => [new ServiceGroupServiceTemplateInput(0, 2), ['hostTemplateId']];

        yield 'a negative service template id' => [new ServiceGroupServiceTemplateInput(1, -2), ['serviceTemplateId']];
    }

    /**
     * @param list<string> $paths
     */
    #[DataProvider('provideRefusedPairs')]
    public function testARefusedIdIsReportedOnItsField(ServiceGroupServiceTemplateInput $input, array $paths): void
    {
        self::assertSame($paths, $this->refusedPaths($input));
    }

    /**
     * @return list<string>
     */
    private function refusedPaths(ServiceGroupServiceTemplateInput $input): array
    {
        $paths = [];
        foreach (Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate($input) as $violation) {
            $paths[] = $violation->getPropertyPath();
        }

        return $paths;
    }
}
