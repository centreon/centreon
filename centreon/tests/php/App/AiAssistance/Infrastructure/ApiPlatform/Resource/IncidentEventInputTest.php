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

use App\AiAssistance\Infrastructure\ApiPlatform\Resource\IncidentEventInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validation;

final class IncidentEventInputTest extends TestCase
{
    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideAcceptedValues(): iterable
    {
        yield 'the longest date' => ['date', str_repeat('é', 64)];

        yield 'the longest type' => ['type', str_repeat('é', 64)];

        yield 'the longest content' => ['content', str_repeat('é', 2000)];

        yield 'the longest author' => ['author', str_repeat('é', 255)];

        yield 'the longest status' => ['status', str_repeat('é', 50)];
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
        yield 'a too long date' => ['date', str_repeat('é', 65)];

        yield 'an empty date' => ['date', ''];

        yield 'a too long type' => ['type', str_repeat('é', 65)];

        yield 'an empty type' => ['type', ''];

        yield 'a too long content' => ['content', str_repeat('é', 2001)];

        yield 'a too long author' => ['author', str_repeat('é', 256)];

        yield 'a too long status' => ['status', str_repeat('é', 51)];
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
            ->validatePropertyValue(IncidentEventInput::class, $property, $value);
    }
}
