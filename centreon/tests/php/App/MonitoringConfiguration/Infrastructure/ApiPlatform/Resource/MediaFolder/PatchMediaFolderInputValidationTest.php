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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\MediaFolder;

use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\MediaFolder\PatchMediaFolderInput;
use App\Shared\Infrastructure\ApiPlatform\CurrentRequestPayload;
use App\Shared\Infrastructure\Validator\Constraints\NotNullWhenProvidedValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;

/**
 * Paths are PHP property paths.
 */
final class PatchMediaFolderInputValidationTest extends TestCase
{
    public function testARenameAndACommentRaiseNoViolation(): void
    {
        self::assertSame([], $this->violations(new PatchMediaFolderInput(name: 'brands', comment: 'Customer logos'), '{"name": "brands", "comment": "Customer logos"}'));
    }

    public function testAnEmptyPayloadRaisesNoViolation(): void
    {
        self::assertSame([], $this->violations(new PatchMediaFolderInput(), '{}'));
    }

    public function testACommentSentAsNullClearsIt(): void
    {
        self::assertSame([], $this->violations(new PatchMediaFolderInput(), '{"comment": null}'));
    }

    public function testANameSentAsNullIsRefused(): void
    {
        self::assertSame(['name' => 'This value cannot be null.'], $this->violations(new PatchMediaFolderInput(), '{"name": null}'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidNames(): iterable
    {
        yield 'blank' => ['', 'This value should not be blank.'];

        yield 'path' => ['../logos', 'The folder name may only contain letters, digits, "_" and "-".'];

        yield 'reserved' => ['dashboards', 'This folder name is reserved.'];
    }

    #[DataProvider('provideInvalidNames')]
    public function testAnInvalidNameIsRefused(string $name, string $message): void
    {
        self::assertSame(['name' => $message], $this->violations(new PatchMediaFolderInput(name: $name), '{"name": "x"}'));
    }

    public function testACommentTooLongIsRefused(): void
    {
        $violations = $this->violations(new PatchMediaFolderInput(comment: str_repeat('a', MediaFolder::COMMENT_MAX_LENGTH + 1)), '{"comment": "x"}');

        self::assertSame(['comment'], array_keys($violations));
    }

    /**
     * @return array<string, string> messages by property path
     */
    private function violations(PatchMediaFolderInput $input, string $body): array
    {
        $requestStack = new RequestStack();
        $requestStack->push(Request::create('/', Request::METHOD_PATCH, content: $body, server: ['CONTENT_TYPE' => 'application/merge-patch+json']));

        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                NotNullWhenProvidedValidator::class => new NotNullWhenProvidedValidator(new CurrentRequestPayload($requestStack)),
            ]))
            ->getValidator();

        $violations = [];
        foreach ($validator->validate($input) as $violation) {
            $violations[$violation->getPropertyPath()] = (string) $violation->getMessage();
        }

        return $violations;
    }
}
