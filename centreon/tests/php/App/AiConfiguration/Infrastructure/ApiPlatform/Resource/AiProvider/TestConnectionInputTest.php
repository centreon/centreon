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

namespace Tests\App\AiConfiguration\Infrastructure\ApiPlatform\Resource\AiProvider;

use App\AiConfiguration\Domain\Model\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Model\AiProvider\ReasoningModeEnum;
use App\AiConfiguration\Infrastructure\ApiPlatform\Resource\AiProvider\TestConnectionInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validation;

final class TestConnectionInputTest extends TestCase
{
    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideAcceptedValues(): iterable
    {
        yield 'the longest defaultModel' => ['defaultModel', str_repeat('é', 255)];

        yield 'the longest apiToken' => ['apiToken', str_repeat('é', 4096)];

        yield 'the longest endpointUrl' => ['endpointUrl', str_repeat('é', 2048)];

        yield 'a known type' => ['type', AiProviderTypeEnum::Bedrock->value];

        yield 'a known defaultModelReasoning' => ['defaultModelReasoning', ReasoningModeEnum::Default->value];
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
        yield 'a too long defaultModel' => ['defaultModel', str_repeat('é', 256)];

        yield 'an empty defaultModel' => ['defaultModel', ''];

        yield 'a too long apiToken' => ['apiToken', str_repeat('é', 4097)];

        yield 'an empty apiToken' => ['apiToken', ''];

        yield 'a too long endpointUrl' => ['endpointUrl', str_repeat('é', 2049)];

        yield 'an empty endpointUrl' => ['endpointUrl', ''];

        yield 'an unknown type' => ['type', 'unknown'];

        yield 'an unknown defaultModelReasoning' => ['defaultModelReasoning', 'unknown'];
    }

    #[DataProvider('provideRefusedValues')]
    public function testAValueOutOfTheLimitsIsRefused(string $property, mixed $value): void
    {
        self::assertNotCount(0, $this->validate($property, $value));
    }

    private function validate(string $property, mixed $value): ConstraintViolationListInterface
    {
        return Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator()
            ->validatePropertyValue(TestConnectionInput::class, $property, $value);
    }
}
