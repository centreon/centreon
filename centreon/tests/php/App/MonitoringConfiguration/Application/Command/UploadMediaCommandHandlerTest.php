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

namespace Tests\App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Application\Command\UploadMediaCommand;
use App\MonitoringConfiguration\Application\Command\UploadMediaCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaExtensionEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Exception\InvalidMediaFileException;
use App\MonitoringConfiguration\Domain\Exception\MediaAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\MediaStorageFailedException;
use App\MonitoringConfiguration\Domain\Exception\MissingMediaDirectoryException;
use App\Security\Domain\Aggregate\ActingUser;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFileStorage;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFileValidator;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFolderRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\OperationJournal;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class UploadMediaCommandHandlerTest extends TestCase
{
    private const FOLDER_ID = 3;

    private FakeMediaRepository $mediaRepository;

    private FakeMediaFolderRepository $folderRepository;

    private FakeMediaFileStorage $storage;

    private FakeMediaFileValidator $validator;

    private OperationJournal $journal;

    private UploadMediaCommandHandler $handler;

    protected function setUp(): void
    {
        $this->journal = new OperationJournal();
        $this->mediaRepository = new FakeMediaRepository();
        $this->mediaRepository->journal = $this->journal;

        $this->folderRepository = new FakeMediaFolderRepository();
        $this->storage = new FakeMediaFileStorage();
        $this->storage->journal = $this->journal;

        $this->validator = new FakeMediaFileValidator();
        $this->validator->uploadedContent = 'PNG bytes';

        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(self::FOLDER_ID), new MediaDirectory('logos')));
        $this->storage->directories['logos'] = true;

        $this->handler = new UploadMediaCommandHandler($this->mediaRepository, $this->folderRepository, $this->storage, $this->validator);
    }

    public function testItRegistersTheImageThenWritesItsValidatedContent(): void
    {
        $media = ($this->handler)($this->command('logo.png', comment: 'Brand'));

        self::assertSame('logo.png', $media->name->value);
        self::assertSame(self::FOLDER_ID, $media->directoryId->value);
        self::assertSame('Brand', $media->comment);
        self::assertSame($media, $this->mediaRepository->find($media->id()->value));
        self::assertSame(['logos/logo.png' => 'PNG bytes'], $this->storage->files);
        self::assertSame(['db:add:logos/logo.png', 'disk:write:logos/logo.png'], $this->journal->entries);
        self::assertSame([['/tmp/php-upload', MediaExtensionEnum::Png]], $this->validator->uploadedFiles);
    }

    public function testANameUsedInTheFolderIsAConflictWithoutOverwrite(): void
    {
        $this->storeImage(40, 'logo.png', 'Former');
        $this->storage->addFile('logos', 'logo.png', 'former bytes');

        try {
            ($this->handler)($this->command('logo.png'));
            self::fail('A conflict was expected.');
        } catch (MediaAlreadyExistsException $exception) {
            self::assertSame(['name' => 'logo.png'], $exception->criteria);
        }

        self::assertSame([], $this->journal->entries);
        self::assertSame('former bytes', $this->storage->files['logos/logo.png']);
    }

    public function testAFileLeftOnDiskWithoutImageIsAConflictWithoutOverwrite(): void
    {
        $this->storage->addFile('logos', 'stray.png', 'stray bytes');

        $this->expectException(MediaAlreadyExistsException::class);

        try {
            ($this->handler)($this->command('stray.png'));
        } finally {
            self::assertSame([], $this->journal->entries);
            self::assertSame([], $this->mediaRepository->all());
        }
    }

    public function testAFileLeftOnDiskWithoutImageIsRegisteredAndReplacedWithOverwrite(): void
    {
        $this->storage->addFile('logos', 'stray.png', 'stray bytes');

        $media = ($this->handler)($this->command('stray.png', overwrite: true));

        self::assertSame('PNG bytes', $this->storage->files['logos/stray.png']);
        self::assertSame($media, $this->mediaRepository->find($media->id()->value));
    }

    public function testOverwritingReplacesTheFileAndKeepsTheIdAndComment(): void
    {
        $this->storeImage(40, 'logo.png', 'Former');
        $this->storage->addFile('logos', 'logo.png', 'former bytes');

        $media = ($this->handler)($this->command('logo.png', overwrite: true));

        self::assertSame(40, $media->id()->value);
        self::assertSame('Former', $media->comment);
        self::assertSame('PNG bytes', $this->storage->files['logos/logo.png']);
        // nothing changes in the database: only the file is written
        self::assertSame(['disk:write:logos/logo.png'], $this->journal->entries);
        self::assertCount(1, $this->mediaRepository->all());
    }

    public function testOverwritingWithACommentReplacesTheComment(): void
    {
        $this->storeImage(40, 'logo.png', 'Former');

        $media = ($this->handler)($this->command('logo.png', comment: 'New', overwrite: true));

        self::assertSame(40, $media->id()->value);
        self::assertSame('New', $media->comment);
        self::assertSame(['db:update:40', 'disk:write:logos/logo.png'], $this->journal->entries);
    }

    public function testNamesDifferingByCaseAreDistinctFiles(): void
    {
        $this->storeImage(40, 'Logo.png');

        $media = ($this->handler)($this->command('logo.png'));

        self::assertNotSame(40, $media->id()->value);
        self::assertCount(2, $this->mediaRepository->all());
    }

    public function testAFolderOutOfTheActorsFoldersIsNotFoundAsTheFolderField(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(8), new MediaDirectory('private')), inRestrictedScope: false);

        try {
            ($this->handler)($this->command('logo.png', folderId: 8));
            self::fail('The folder should not be found.');
        } catch (MediaFolderNotFoundException $exception) {
            self::assertSame(['folderId' => 8], $exception->criteria);
        }

        self::assertSame([], $this->journal->entries);
        self::assertSame([], $this->validator->uploadedFiles);
    }

    public function testAnUnrestrictedActorReachesEveryUserFolder(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(8), new MediaDirectory('private')), inRestrictedScope: false);

        $media = ($this->handler)($this->command('logo.png', folderId: 8, actor: TestActingUsers::unrestricted()));

        self::assertSame(8, $media->directoryId->value);
    }

    public function testASystemFolderIsNotFoundEvenForAnUnrestrictedActor(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(9), new MediaDirectory('dashboards')));

        $this->expectException(MediaFolderNotFoundException::class);

        try {
            ($this->handler)($this->command('logo.png', folderId: 9, actor: TestActingUsers::unrestricted()));
        } finally {
            self::assertSame([], $this->journal->entries);
        }
    }

    public function testAnUnknownFolderIsNotFound(): void
    {
        $this->expectException(MediaFolderNotFoundException::class);

        ($this->handler)($this->command('logo.png', folderId: 999));
    }

    public function testAnInvalidFileIsNeitherRegisteredNorWritten(): void
    {
        $this->validator->uploadFailure = InvalidMediaFileException::contentMismatch('png');

        $this->expectException(InvalidMediaFileException::class);

        try {
            ($this->handler)($this->command('logo.png'));
        } finally {
            self::assertSame([], $this->journal->entries);
            self::assertSame([], $this->mediaRepository->all());
        }
    }

    public function testAnInvalidFileDoesNotTouchTheImageItWouldReplace(): void
    {
        $this->storeImage(40, 'logo.png', 'Former');
        $this->storage->addFile('logos', 'logo.png', 'former bytes');
        $this->validator->uploadFailure = InvalidMediaFileException::tooLarge(Media::MAX_FILE_SIZE);

        $this->expectException(InvalidMediaFileException::class);

        try {
            ($this->handler)($this->command('logo.png', comment: 'New', overwrite: true));
        } finally {
            self::assertSame([], $this->journal->entries);
            self::assertSame('former bytes', $this->storage->files['logos/logo.png']);
        }
    }

    public function testADatabaseFailureLeavesTheDiskUntouched(): void
    {
        $this->mediaRepository->writeFailure = new \RuntimeException('Database down');

        $this->expectExceptionMessage('Database down');

        try {
            ($this->handler)($this->command('logo.png'));
        } finally {
            self::assertSame([], $this->storage->calls);
            self::assertArrayNotHasKey('logos/logo.png', $this->storage->files);
        }
    }

    public function testAFailedWriteIsLetThroughSoThatTheBusRollsTheDatabaseBack(): void
    {
        $this->storage->failures['write'] = new MediaStorageFailedException('The file of the image "logos/logo.png" cannot be written.');

        $this->expectException(MediaStorageFailedException::class);

        try {
            ($this->handler)($this->command('logo.png'));
        } finally {
            self::assertSame(['db:add:logos/logo.png', 'disk:write:logos/logo.png'], $this->journal->entries);
        }
    }

    public function testItLocksTheFolderBeforeCheckingTheName(): void
    {
        $this->folderRepository->journal = $this->journal;
        $this->journal->withLocksAndReads = true;

        ($this->handler)($this->command('logo.png'));

        self::assertSame(['db:lock-folder:' . self::FOLDER_ID, 'read:folder:' . self::FOLDER_ID, 'read:inspect:logos', 'read:media-named:' . self::FOLDER_ID . '/logo.png'], array_slice($this->journal->entries, 0, 4));
        self::assertSame([self::FOLDER_ID], $this->folderRepository->lockingReads, 'The folder is read for an update.');
        self::assertSame(['db:add:logos/logo.png', 'disk:write:logos/logo.png'], array_slice($this->journal->entries, -2));
    }

    public function testAFolderWhoseDirectoryIsABrokenLinkIsAConflictWithoutAnyWrite(): void
    {
        unset($this->storage->directories['logos']);
        $this->storage->danglingDirectoryLinks['logos'] = true;

        try {
            ($this->handler)($this->command('logo.png'));
            self::fail('A conflict was expected.');
        } catch (MissingMediaDirectoryException $exception) {
            self::assertSame(['id' => self::FOLDER_ID], $exception->criteria);
            self::assertStringContainsString('link that leads to no reachable directory', $exception->getMessage());
        }

        self::assertSame([], $this->journal->entries);
        self::assertSame([], $this->validator->uploadedFiles);
    }

    public function testAFolderWhoseDirectoryIsALinkIsWrittenThroughIt(): void
    {
        $this->storage->linkedDirectories['logos'] = true;

        ($this->handler)($this->command('logo.png'));

        self::assertSame(['db:add:logos/logo.png', 'disk:write:logos/logo.png'], $this->journal->entries);
    }

    public function testAFolderWhoseDirectoryIsMissingGetsItBackWithTheFile(): void
    {
        unset($this->storage->directories['logos']);

        ($this->handler)($this->command('logo.png'));

        self::assertSame(['logos/logo.png' => 'PNG bytes'], $this->storage->files);
        self::assertArrayHasKey('logos', $this->storage->directories);
    }

    public function testALegacyFolderWhoseDirectoryDiffersFromItsNameIsWrittenToItsDirectory(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(9), new MediaDirectory('Brand'), null, new MediaDirectory('brand_dir')));

        $media = ($this->handler)($this->command('logo.png', folderId: 9));

        self::assertSame('brand_dir', $media->directory->value);
        self::assertSame('Brand', $media->folderName->value);
        self::assertSame(['brand_dir/logo.png' => 'PNG bytes'], array_intersect_key($this->storage->files, ['brand_dir/logo.png' => true]));
    }

    private function storeImage(int $id, string $filename, ?string $comment = null): void
    {
        $this->mediaRepository->store(new Media(
            new MediaId($id),
            new MediaName($filename),
            new MediaDirectory('logos'),
            new MediaDirectoryId(self::FOLDER_ID),
            $comment,
        ));
    }

    private function command(
        string $filename,
        ?string $comment = null,
        bool $overwrite = false,
        int $folderId = self::FOLDER_ID,
        ?ActingUser $actor = null,
    ): UploadMediaCommand {
        return new UploadMediaCommand(
            folderId: new MediaDirectoryId($folderId),
            name: new MediaName($filename),
            uploadedFilePath: '/tmp/php-upload',
            comment: $comment,
            overwrite: $overwrite,
            actor: $actor ?? TestActingUsers::restricted(7),
        );
    }
}
