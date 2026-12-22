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
use App\AiConfiguration\Infrastructure\ApiPlatform\Resource\AiProvider\CreateAiProviderInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validation;

final class CreateAiProviderInputTest extends TestCase
{
    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideAcceptedValues(): iterable
    {
        yield 'the longest name' => ['name', str_repeat('é', 255)];

        yield 'the longest defaultModel' => ['defaultModel', str_repeat('é', 255)];

        yield 'the longest fastModel' => ['fastModel', str_repeat('é', 255)];

        yield 'the longest description' => ['description', str_repeat('é', 65535)];

        yield 'the longest apiToken' => ['apiToken', str_repeat('é', 4096)];

        yield 'a known type' => ['type', AiProviderTypeEnum::Bedrock->value];

        yield 'a known defaultModelReasoning' => ['defaultModelReasoning', ReasoningModeEnum::Default->value];

        yield 'a known fastModelReasoning' => ['fastModelReasoning', ReasoningModeEnum::Default->value];

        yield 'an endpoint without a top-level domain' => ['endpointUrl', 'http://ollama:11434'];

        yield 'the longest endpointUrl' => ['endpointUrl', str_pad('https://llm.example.org/', 2048, 'a')];

        yield 'a currency code' => ['currency', 'USD'];

        yield 'a free priceDefaultInput' => ['priceDefaultInput', 0.0];

        yield 'a free priceDefaultOutput' => ['priceDefaultOutput', 0.0];

        yield 'a free priceFastInput' => ['priceFastInput', 0.0];

        yield 'a free priceFastOutput' => ['priceFastOutput', 0.0];

        yield 'a limitDaily' => ['limitDaily', 0.5];

        yield 'a limitMonthly' => ['limitMonthly', 0.5];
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

        yield 'a too long defaultModel' => ['defaultModel', str_repeat('é', 256)];

        yield 'an empty defaultModel' => ['defaultModel', ''];

        yield 'a too long fastModel' => ['fastModel', str_repeat('é', 256)];

        yield 'an empty fastModel' => ['fastModel', ''];

        yield 'a too long description' => ['description', str_repeat('é', 65536)];

        yield 'an empty description' => ['description', ''];

        yield 'a too long apiToken' => ['apiToken', str_repeat('é', 4097)];

        yield 'an empty apiToken' => ['apiToken', ''];

        yield 'an unknown type' => ['type', 'unknown'];

        yield 'an unknown defaultModelReasoning' => ['defaultModelReasoning', 'unknown'];

        yield 'an unknown fastModelReasoning' => ['fastModelReasoning', 'unknown'];

        yield 'an endpoint that is not a URL' => ['endpointUrl', 'ollama'];

        yield 'an empty endpointUrl' => ['endpointUrl', ''];

        yield 'a too long endpointUrl' => ['endpointUrl', str_pad('https://llm.example.org/', 2049, 'a')];

        yield 'a too short currency' => ['currency', 'US'];

        yield 'a too long currency' => ['currency', 'EURO'];

        yield 'a negative priceDefaultInput' => ['priceDefaultInput', -0.5];

        yield 'a negative priceDefaultOutput' => ['priceDefaultOutput', -0.5];

        yield 'a negative priceFastInput' => ['priceFastInput', -0.5];

        yield 'a negative priceFastOutput' => ['priceFastOutput', -0.5];

        yield 'a zero limitDaily' => ['limitDaily', 0.0];

        yield 'a zero limitMonthly' => ['limitMonthly', 0.0];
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
            ->validatePropertyValue(CreateAiProviderInput::class, $property, $value);
    }
}
