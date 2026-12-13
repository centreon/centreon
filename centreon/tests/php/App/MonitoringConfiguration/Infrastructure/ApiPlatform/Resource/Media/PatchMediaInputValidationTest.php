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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media;

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\PatchMediaInput;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleMediaFolderValidator;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Infrastructure\ApiPlatform\CurrentRequestPayload;
use App\Shared\Infrastructure\Validator\Constraints\NotNullWhenProvidedValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFolderRepository;

/**
 * The rename, move and comment rules on the input DTO. The user holds folder 1 only. Paths are PHP property paths.
 */
final class PatchMediaInputValidationTest extends TestCase
{
    public function testAFullPayloadRaisesNoViolation(): void
    {
        self::assertSame([], $this->violations(new PatchMediaInput(name: 'brand-Logo_2', folderId: 1, comment: 'Moved'), '{"name": "brand-Logo_2", "folder_id": 1, "comment": "Moved"}'));
    }

    public function testAnEmptyPayloadRaisesNoViolation(): void
    {
        self::assertSame([], $this->violations(new PatchMediaInput(), '{}'));
    }

    public function testACommentSentAsNullClearsIt(): void
    {
        self::assertSame([], $this->violations(new PatchMediaInput(), '{"comment": null}'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidNames(): iterable
    {
        $pattern = 'The name may only contain letters, digits, "_" and "-".';

        yield 'a second extension' => ['logo.php', $pattern];

        yield 'an extension' => ['logo.png', $pattern];

        yield 'a hidden file' => ['.htaccess', $pattern];

        yield 'a path' => ['../logo', $pattern];

        yield 'a slash' => ['icons/logo', $pattern];

        yield 'a space' => ['my logo', $pattern];

        yield 'empty' => ['', 'This value is too short. It should have 1 character or more.'];

        yield 'too long' => [str_repeat('a', 251), 'This value is too long. It should have 250 characters or less.'];
    }

    #[DataProvider('provideInvalidNames')]
    public function testAnInvalidNameIsRefused(string $name, string $message): void
    {
        self::assertSame(['name' => $message], $this->violations(new PatchMediaInput(name: $name), '{"name": "x"}'));
    }

    public function testANameSentAsNullIsRefused(): void
    {
        self::assertSame(['name' => 'This value cannot be null.'], $this->violations(new PatchMediaInput(), '{"name": null}'));
    }

    public function testAFolderSentAsNullIsRefused(): void
    {
        self::assertSame(['folderId' => 'This value cannot be null.'], $this->violations(new PatchMediaInput(), '{"folder_id": null}'));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function provideInvalidFolderIds(): iterable
    {
        yield 'zero' => [0, 'This value should be positive.'];

        yield 'out of the user folders' => [2, 'This image folder does not exist or is not accessible.'];
    }

    #[DataProvider('provideInvalidFolderIds')]
    public function testAnInvalidFolderIsRefused(int $folderId, string $message): void
    {
        self::assertSame(['folderId' => $message], $this->violations(new PatchMediaInput(folderId: $folderId), '{"folder_id": 1}'));
    }

    public function testACommentTooLongIsRefused(): void
    {
        $violations = $this->violations(new PatchMediaInput(comment: str_repeat('a', Media::COMMENT_MAX_LENGTH + 1)), '{"comment": "x"}');

        self::assertSame(['comment'], array_keys($violations));
    }

    /**
     * @return array<string, string> messages by property path
     */
    private function violations(PatchMediaInput $input, string $body): array
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new CredentialUser(new Credential(new CredentialIdentifier('user'), new UserId(7), active: true)));

        $folders = new FakeMediaFolderRepository();
        $folders->store(new MediaFolder(new MediaDirectoryId(1), new MediaDirectory('logos')));
        $folders->store(new MediaFolder(new MediaDirectoryId(2), new MediaDirectory('private')), inRestrictedScope: false);

        $requestStack = new RequestStack();
        $requestStack->push(Request::create('/', Request::METHOD_PATCH, content: $body, server: ['CONTENT_TYPE' => 'application/merge-patch+json']));

        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                AccessibleMediaFolderValidator::class => new AccessibleMediaFolderValidator($security, $folders),
                NotNullWhenProvidedValidator::class => new NotNullWhenProvidedValidator(new CurrentRequestPayload($requestStack)),
            ]))
            ->getValidator();

        $violations = [];
        foreach ($validator->validate($input) as $violation) {
            $violations[$violation->getPropertyPath()] = (string) $violation->getMessage();
        }
        ksort($violations);

        return $violations;
    }
}
