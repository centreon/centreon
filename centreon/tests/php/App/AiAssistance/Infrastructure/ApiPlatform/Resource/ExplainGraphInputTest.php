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

use App\AiAssistance\Application\Command\ExplainGraphCommand;
use App\AiAssistance\Infrastructure\ApiPlatform\Resource\ExplainGraphInput;
use App\AiAssistance\Infrastructure\ApiPlatform\Resource\GraphMetricInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validation;

final class ExplainGraphInputTest extends TestCase
{
    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideAcceptedValues(): iterable
    {
        yield 'the longest name' => ['name', str_repeat('é', 255)];

        yield 'the longest resourceType' => ['resourceType', str_repeat('é', 50)];

        yield 'the longest parentName' => ['parentName', str_repeat('é', 255)];

        yield 'the longest timeRange' => ['timeRange', str_repeat('é', 255)];

        yield 'the longest performanceData' => ['performanceData', str_repeat('é', 10000)];
    }

    #[DataProvider('provideAcceptedValues')]
    public function testAValueWithinTheLimitsIsAccepted(string $property, mixed $value): void
    {
        self::assertCount(0, $this->validate($property, $value));
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideRefusedValues(): iterable
    {
        yield 'a too long name' => ['name', str_repeat('é', 256)];

        yield 'an empty name' => ['name', ''];

        yield 'a too long resourceType' => ['resourceType', str_repeat('é', 51)];

        yield 'an empty resourceType' => ['resourceType', ''];

        yield 'a too long parentName' => ['parentName', str_repeat('é', 256)];

        yield 'a too long timeRange' => ['timeRange', str_repeat('é', 256)];

        yield 'a too long performanceData' => ['performanceData', str_repeat('é', 10001)];
    }

    #[DataProvider('provideRefusedValues')]
    public function testAValueOutOfTheLimitsIsRefused(string $property, mixed $value): void
    {
        self::assertNotCount(0, $this->validate($property, $value));
    }

    public function testTheNumberOfMetricsIsLimited(): void
    {
        $item = new GraphMetricInput('rta');

        self::assertCount(0, $this->validate('metrics', array_fill(0, 1, $item)));
        self::assertCount(0, $this->validate('metrics', array_fill(0, ExplainGraphCommand::MAX_METRICS, $item)));
        self::assertCount(1, $this->validate('metrics', []));
        self::assertCount(1, $this->validate('metrics', array_fill(0, ExplainGraphCommand::MAX_METRICS + 1, $item)));
    }

    public function testEachOfTheMetricsIsValidated(): void
    {
        $input = new ExplainGraphInput('Ping', 'service', metrics: [new GraphMetricInput('rta'), new GraphMetricInput('')]);

        $violations = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate($input);

        self::assertCount(1, $violations);
        self::assertSame('metrics[1].name', $violations->get(0)->getPropertyPath());
    }

    private function validate(string $property, mixed $value): ConstraintViolationListInterface
    {
        return Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator()
            ->validatePropertyValue(ExplainGraphInput::class, $property, $value);
    }
}
