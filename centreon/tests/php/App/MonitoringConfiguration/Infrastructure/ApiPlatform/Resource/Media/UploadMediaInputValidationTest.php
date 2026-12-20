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
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\UploadMediaInput;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleMediaFolderValidator;
use App\MonitoringConfiguration\Infrastructure\Validator\ValidMediaFileValidator;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Security\CredentialUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFileValidator;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFolderRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\TemporaryMediaRoot;

/**
 * The upload form's rules on the input DTO. The user holds folder 1 only; the file checks are pinned by
 * ValidMediaFileValidatorTest. Paths are PHP property paths.
 */
final class UploadMediaInputValidationTest extends TestCase
{
    use TemporaryMediaRoot;

    protected function setUp(): void
    {
        $this->createMediaRoot();
    }

    protected function tearDown(): void
    {
        $this->removeMediaRoot();
    }

    public function testAnUploadToAnExistingFolderRaisesNoViolation(): void
    {
        self::assertSame([], $this->violations(new UploadMediaInput(file: $this->file(), folderId: 1, comment: 'Company logo', overwrite: true)));
    }

    public function testAnUploadToANewFolderRaisesNoViolation(): void
    {
        self::assertSame([], $this->violations(new UploadMediaInput(file: $this->file(), folderName: 'new-folder_2')));
    }

    public function testAFileIsRequired(): void
    {
        self::assertSame(['file' => 'A file is required.'], $this->violations(new UploadMediaInput(folderId: 1)));
    }

    public function testATargetFolderIsRequired(): void
    {
        self::assertSame(['' => 'Send either "folder_id" or "folder_name".'], $this->violations(new UploadMediaInput(file: $this->file())));
    }

    public function testBothTargetFoldersCannotBeSent(): void
    {
        self::assertSame(
            ['' => 'Send either "folder_id" or "folder_name".'],
            $this->violations(new UploadMediaInput(file: $this->file(), folderId: 1, folderName: 'logos')),
        );
    }

    /**
     * @return iterable<string, array{int|string, string}>
     */
    public static function provideInvalidFolderIds(): iterable
    {
        yield 'text' => ['abc', 'The folder id must be a positive integer.'];

        yield 'zero' => [0, 'The folder id must be a positive integer.'];

        yield 'negative' => [-3, 'The folder id must be a positive integer.'];

        yield 'out of the user folders' => [2, 'This image folder does not exist or is not accessible.'];

        yield 'unknown' => [404, 'This image folder does not exist or is not accessible.'];
    }

    #[DataProvider('provideInvalidFolderIds')]
    public function testAnInvalidFolderIdIsRefused(int|string $folderId, string $message): void
    {
        self::assertSame(['folderId' => $message], $this->violations(new UploadMediaInput(file: $this->file(), folderId: $folderId)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidFolderNames(): iterable
    {
        $pattern = 'The folder name may only contain letters, digits, "_" and "-".';

        yield 'path traversal' => ['../etc', $pattern];

        yield 'slash' => ['a/b', $pattern];

        yield 'space' => ['my logos', $pattern];

        yield 'dot' => ['logos.old', $pattern];

        yield 'too long' => [str_repeat('a', MediaDirectory::MAX_LENGTH + 1), 'This value is too long. It should have 255 characters or less.'];

        yield 'centreon-map' => ['centreon-map', 'This folder name is reserved.'];

        yield 'dashboards' => ['dashboards', 'This folder name is reserved.'];

        yield 'ppm' => ['ppm', 'This folder name is reserved.'];
    }

    #[DataProvider('provideInvalidFolderNames')]
    public function testAnInvalidFolderNameIsRefused(string $folderName, string $message): void
    {
        self::assertSame(['folderName' => $message], $this->violations(new UploadMediaInput(file: $this->file(), folderName: $folderName)));
    }

    public function testACommentTooLongIsRefused(): void
    {
        $violations = $this->violations(new UploadMediaInput(file: $this->file(), folderId: 1, comment: str_repeat('a', Media::COMMENT_MAX_LENGTH + 1)));

        self::assertSame(['comment'], array_keys($violations));
    }

    public function testAnOverwriteThatIsNotABooleanIsRefused(): void
    {
        self::assertSame(
            ['overwrite' => 'The overwrite field must be true or false.'],
            $this->violations(new UploadMediaInput(file: $this->file(), folderId: 1, overwrite: 'maybe')),
        );
    }

    private function file(): UploadedFile
    {
        return new UploadedFile($this->writeMediaFile('uploads', bin2hex(random_bytes(4)), 'content'), 'logo.png', null, null, test: true);
    }

    /**
     * @return array<string, string> messages by property path
     */
    private function violations(UploadMediaInput $input): array
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new CredentialUser(new Credential(new CredentialIdentifier('user'), new UserId(7), active: true)));

        $folders = new FakeMediaFolderRepository();
        $folders->store(new MediaFolder(new MediaDirectoryId(1), new MediaDirectory('logos')));
        $folders->store(new MediaFolder(new MediaDirectoryId(2), new MediaDirectory('private')), inRestrictedScope: false);

        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                AccessibleMediaFolderValidator::class => new AccessibleMediaFolderValidator($security, $folders),
                ValidMediaFileValidator::class => new ValidMediaFileValidator(new FakeMediaFileValidator()),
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
