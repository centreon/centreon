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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Host;

use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Host\PatchHostInput;
use App\Shared\Infrastructure\ApiPlatform\CurrentRequestPayload;
use App\Shared\Infrastructure\Validator\Constraints\NotNullWhenProvidedValidator;
use App\Shared\Infrastructure\Validator\Constraints\WhenPlatformValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;

/**
 * Cloud creates the services of the templates itself, so it refuses the flag that asks for them; on-premise accepts it.
 */
final class PatchHostInputValidationTest extends TestCase
{
    #[DataProvider('provideFlagValues')]
    public function testCloudRefusesTheServicesFlag(bool $value): void
    {
        self::assertSame(
            ['This field is not available on a Cloud platform.'],
            $this->violations(new PatchHostInput(createServicesLinkedToTemplates: $value), isCloudPlatform: true),
        );
    }

    #[DataProvider('provideFlagValues')]
    public function testOnPremiseAcceptsTheServicesFlag(bool $value): void
    {
        self::assertSame([], $this->violations(new PatchHostInput(createServicesLinkedToTemplates: $value), isCloudPlatform: false));
    }

    public function testCloudAcceptsAPatchWithoutTheServicesFlag(): void
    {
        self::assertSame([], $this->violations(new PatchHostInput(), isCloudPlatform: true));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function provideFlagValues(): iterable
    {
        yield 'asked' => [true];

        yield 'declined' => [false];
    }

    /**
     * @return list<string>
     */
    private function violations(PatchHostInput $input, bool $isCloudPlatform): array
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                WhenPlatformValidator::class => new WhenPlatformValidator($isCloudPlatform),
                NotNullWhenProvidedValidator::class => new NotNullWhenProvidedValidator(new CurrentRequestPayload(new RequestStack())),
            ]))
            ->getValidator();

        $messages = [];
        foreach ($validator->validateProperty($input, 'createServicesLinkedToTemplates') as $violation) {
            $messages[] = (string) $violation->getMessage();
        }

        return $messages;
    }
}
