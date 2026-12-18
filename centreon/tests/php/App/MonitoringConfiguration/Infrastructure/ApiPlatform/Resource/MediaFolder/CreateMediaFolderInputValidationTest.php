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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\MediaFolder\CreateMediaFolderInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/**
 * Paths are PHP property paths.
 */
final class CreateMediaFolderInputValidationTest extends TestCase
{
    public function testAValidFolderRaisesNoViolation(): void
    {
        self::assertSame([], $this->violations(new CreateMediaFolderInput(name: 'Brand-logos_2026', comment: 'Customer logos')));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidNames(): iterable
    {
        $pattern = 'The folder name may only contain letters, digits, "_" and "-".';

        yield 'blank' => ['', 'This value should not be blank.'];

        yield 'path traversal' => ['..', $pattern];

        yield 'slash' => ['a/b', $pattern];

        yield 'space' => ['my logos', $pattern];

        yield 'accent' => ['écrans', $pattern];

        yield 'too long' => [str_repeat('a', MediaDirectory::MAX_LENGTH + 1), 'This value is too long. It should have 255 characters or less.'];

        yield 'centreon-map' => ['centreon-map', 'This folder name is reserved.'];

        yield 'dashboards' => ['dashboards', 'This folder name is reserved.'];

        yield 'ppm' => ['ppm', 'This folder name is reserved.'];
    }

    #[DataProvider('provideInvalidNames')]
    public function testAnInvalidNameIsRefused(string $name, string $message): void
    {
        self::assertSame(['name' => $message], $this->violations(new CreateMediaFolderInput(name: $name)));
    }

    public function testACommentTooLongIsRefused(): void
    {
        $violations = $this->violations(new CreateMediaFolderInput(name: 'logos', comment: str_repeat('a', MediaFolder::COMMENT_MAX_LENGTH + 1)));

        self::assertSame(['comment'], array_keys($violations));
    }

    /**
     * @return array<string, string> messages by property path
     */
    private function violations(CreateMediaFolderInput $input): array
    {
        $violations = [];
        foreach (Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate($input) as $violation) {
            $violations[$violation->getPropertyPath()] = (string) $violation->getMessage();
        }

        return $violations;
    }
}
