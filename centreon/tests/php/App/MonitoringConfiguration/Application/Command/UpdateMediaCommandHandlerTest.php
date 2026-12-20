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

use App\MonitoringConfiguration\Application\Command\UpdateMediaCommand;
use App\MonitoringConfiguration\Application\Command\UpdateMediaCommandHandler;
use App\MonitoringConfiguration\Application\Service\MediaFolderLocks;
use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Exception\MediaAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\MediaMovedMeanwhileException;
use App\MonitoringConfiguration\Domain\Exception\MediaNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\MediaStorageFailedException;
use App\MonitoringConfiguration\Domain\Exception\MissingMediaDirectoryException;
use App\MonitoringConfiguration\Domain\Exception\MissingMediaFileException;
use App\MonitoringConfiguration\Domain\Exception\SharedMediaImageException;
use App\MonitoringConfiguration\Domain\Exception\UnmovableMediaException;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\NoValue;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFileStorage;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFolderRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\OperationJournal;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class UpdateMediaCommandHandlerTest extends TestCase
{
    private const LOGOS = 3;
    private const ICONS = 4;
    private const IMAGE_ID = 40;

    private FakeMediaRepository $mediaRepository;

    private FakeMediaFolderRepository $folderRepository;

    private FakeMediaFileStorage $storage;

    private OperationJournal $journal;

    private UpdateMediaCommandHandler $handler;

    protected function setUp(): void
    {
        $this->journal = new OperationJournal();
        $this->mediaRepository = new FakeMediaRepository();
        $this->mediaRepository->journal = $this->journal;

        $this->folderRepository = new FakeMediaFolderRepository();
        $this->storage = new FakeMediaFileStorage();
        $this->storage->journal = $this->journal;

        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(self::LOGOS), new MediaDirectory('logos')));
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(self::ICONS), new MediaDirectory('icons')));
        $this->storeImage(self::IMAGE_ID, 'logo.png', self::LOGOS, 'logos', 'Brand');
        $this->storage->addFile('logos', 'logo.png', 'bytes');

        $this->handler = new UpdateMediaCommandHandler($this->mediaRepository, $this->folderRepository, $this->storage, new MediaFolderLocks($this->mediaRepository, $this->folderRepository));
    }

    public function testRenamingKeepsTheExtensionAndTheIdAndRenamesTheFileLast(): void
    {
        ($this->handler)($this->command(baseName: 'brand'));

        $media = $this->image();
        self::assertSame('brand.png', $media->name->value);
        self::assertSame(['logos/brand.png' => 'bytes'], $this->storage->files);
        self::assertSame(['db:update:40', 'disk:move:logos/logo.png>logos/brand.png'], $this->journal->entries);
    }

    public function testMovingToAnotherOfTheActorsFoldersMovesTheFileAndKeepsTheId(): void
    {
        ($this->handler)($this->command(folderId: self::ICONS));

        $media = $this->image();
        self::assertSame(self::ICONS, $media->directoryId->value);
        self::assertSame('icons', $media->directory->value);
        self::assertSame(['icons/logo.png' => 'bytes'], $this->storage->files);
        self::assertSame(['db:update:40', 'disk:move:logos/logo.png>icons/logo.png'], $this->journal->entries);
    }

    public function testRenamingAndMovingAtOnce(): void
    {
        ($this->handler)($this->command(baseName: 'brand', folderId: self::ICONS));

        self::assertSame(['icons/brand.png' => 'bytes'], $this->storage->files);
    }

    public function testMovingToItsOwnFolderMovesNothing(): void
    {
        ($this->handler)($this->command(folderId: self::LOGOS));

        self::assertSame(['db:update:40'], $this->journal->entries);
    }

    public function testRenamingToItsOwnNameMovesNothing(): void
    {
        ($this->handler)($this->command(baseName: 'logo'));

        self::assertSame(['db:update:40'], $this->journal->entries);
    }

    public function testAFolderOutOfTheActorsFoldersIsNotFoundAsTheFolderField(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(8), new MediaDirectory('private')), inRestrictedScope: false);

        try {
            ($this->handler)($this->command(folderId: 8));
            self::fail('The folder should not be found.');
        } catch (MediaFolderNotFoundException $exception) {
            self::assertSame(['folderId' => 8], $exception->criteria);
        }

        self::assertSame([], $this->journal->entries);
        self::assertSame(self::LOGOS, $this->image()->directoryId->value);
        self::assertSame([], $this->mediaRepository->updated);
    }

    public function testASystemFolderIsNotATarget(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(9), new MediaDirectory('ppm')));

        $this->expectException(MediaFolderNotFoundException::class);

        try {
            ($this->handler)($this->command(folderId: 9, actor: TestActingUsers::unrestricted()));
        } finally {
            self::assertSame([], $this->journal->entries);
        }
    }

    public function testAnImageOutOfTheActorsFoldersIsNotFound(): void
    {
        $this->storeImage(41, 'secret.png', self::LOGOS, 'logos', inRestrictedScope: false);

        try {
            ($this->handler)($this->command(baseName: 'other', id: 41));
            self::fail('The image should not be found.');
        } catch (MediaNotFoundException $exception) {
            self::assertSame(['id' => 41], $exception->criteria);
        }

        self::assertSame([], $this->journal->entries);
    }

    public function testAnImageOfASystemFolderIsNotFound(): void
    {
        $this->storeImage(42, 'map.png', 10, 'centreon-map');

        $this->expectException(MediaNotFoundException::class);

        ($this->handler)($this->command(baseName: 'other', id: 42, actor: TestActingUsers::unrestricted()));
    }

    public function testAnUnknownImageIsNotFound(): void
    {
        $this->expectException(MediaNotFoundException::class);

        ($this->handler)($this->command(comment: 'x', id: 999));
    }

    public function testANameTakenByAnotherImageOfTheTargetFolderIsAConflict(): void
    {
        $this->storeImage(41, 'logo.png', self::ICONS, 'icons');

        $this->expectException(MediaAlreadyExistsException::class);

        try {
            ($this->handler)($this->command(folderId: self::ICONS));
        } finally {
            self::assertSame([], $this->journal->entries);
            self::assertSame(['logos/logo.png' => 'bytes'], $this->storage->files);
            self::assertSame([], $this->mediaRepository->updated);
        }
    }

    public function testMovingToAFolderSharingItsDirectoryChecksTheNameThere(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(5), new MediaDirectory('Logos_old'), null, new MediaDirectory('logos')));
        $this->storeImage(41, 'logo.png', 5, 'logos');

        $this->expectException(MediaAlreadyExistsException::class);

        try {
            ($this->handler)($this->command(folderId: 5));
        } finally {
            self::assertSame([], $this->journal->entries);
            self::assertSame([], $this->mediaRepository->updated);
        }
    }

    public function testMovingToAFolderSharingItsDirectoryMovesTheLinkOnly(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(5), new MediaDirectory('Logos_old'), null, new MediaDirectory('logos')));

        ($this->handler)($this->command(folderId: 5));

        self::assertSame(5, $this->image()->directoryId->value);
        self::assertSame(['logos/logo.png' => 'bytes'], $this->storage->files);
        self::assertSame(['db:update:40'], $this->journal->entries);
    }

    public function testANameTakenByAFileLeftOnDiskIsAConflict(): void
    {
        $this->storage->addFile('logos', 'brand.png', 'stray');

        $this->expectException(MediaAlreadyExistsException::class);

        try {
            ($this->handler)($this->command(baseName: 'brand'));
        } finally {
            self::assertSame([], $this->journal->entries);
            self::assertSame('stray', $this->storage->files['logos/brand.png']);
        }
    }

    public function testAnUnsafeNameIsRefusedBeforeAnyWrite(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        try {
            ($this->handler)($this->command(baseName: '../evil'));
        } finally {
            self::assertSame([], $this->journal->entries);
        }
    }

    public function testACommentLeftOutIsUntouched(): void
    {
        ($this->handler)($this->command(baseName: 'brand'));

        self::assertSame('Brand', $this->image()->comment);
    }

    public function testACommentAloneIsSavedWithoutTouchingTheFile(): void
    {
        ($this->handler)($this->command(comment: 'New'));

        self::assertSame('New', $this->image()->comment);
        self::assertSame(['db:update:40'], $this->journal->entries);
    }

    public function testANullCommentClearsIt(): void
    {
        ($this->handler)($this->command(comment: null));

        self::assertNull($this->image()->comment);
    }

    public function testADatabaseFailureLeavesTheFileWhereItIs(): void
    {
        $this->mediaRepository->writeFailure = new \RuntimeException('Database down');

        $this->expectExceptionMessage('Database down');

        try {
            ($this->handler)($this->command(baseName: 'brand', folderId: self::ICONS));
        } finally {
            self::assertSame([], $this->storage->calls);
            self::assertSame(['logos/logo.png' => 'bytes'], $this->storage->files);
        }
    }

    public function testAFailedMoveIsLetThroughSoThatTheBusRollsTheDatabaseBack(): void
    {
        $this->storage->failures['move'] = new MediaStorageFailedException('cannot be moved');

        $this->expectException(MediaStorageFailedException::class);

        try {
            ($this->handler)($this->command(baseName: 'brand'));
        } finally {
            self::assertSame(['db:update:40', 'disk:move:logos/logo.png>logos/brand.png'], $this->journal->entries);
        }
    }

    public function testAMoveLocksBothFoldersInAscendingOrderBeforeReadingTheImageOrWritingAnything(): void
    {
        // the image moves from the folder of the higher id to the one of the lower id
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(2), new MediaDirectory('brands')));
        $this->folderRepository->journal = $this->journal;

        $this->storage->journal = $this->journal;
        $this->journal->withLocksAndReads = true;

        ($this->handler)($this->command(folderId: 2));

        self::assertSame([
            'read:folder-of:' . self::IMAGE_ID,
            'db:lock-folder:2',
            'db:lock-folder:' . self::LOGOS,
            'read:media:' . self::IMAGE_ID,
            'read:folder:2',
        ], array_slice($this->journal->entries, 0, 5));
        self::assertSame(['db:update:' . self::IMAGE_ID, 'disk:move:logos/logo.png>brands/logo.png'], array_slice($this->journal->entries, -2));
    }

    public function testARenameLocksTheFolderOfTheImageBeforeReadingIt(): void
    {
        $this->folderRepository->journal = $this->journal;
        $this->journal->withLocksAndReads = true;

        ($this->handler)($this->command(baseName: 'brand'));

        self::assertSame(['read:folder-of:' . self::IMAGE_ID, 'db:lock-folder:' . self::LOGOS, 'read:media:' . self::IMAGE_ID], array_slice($this->journal->entries, 0, 3));
    }

    public function testAnImageMovedByAnotherWriteBeforeTheLocksIsRefusedWithoutAnyWrite(): void
    {
        $this->mediaRepository->afterFolderLookup = static function (FakeMediaRepository $repository): void {
            $repository->store(new Media(new MediaId(self::IMAGE_ID), new MediaName('logo.png'), new MediaDirectory('icons'), new MediaDirectoryId(self::ICONS)));
        };

        try {
            ($this->handler)($this->command(baseName: 'brand'));
            self::fail('The image moved meanwhile must be refused.');
        } catch (MediaMovedMeanwhileException $exception) {
            self::assertSame(40909, $exception->getCode());
            self::assertSame('The image was moved meanwhile: reload and try again.', $exception->getMessage());
        }

        self::assertSame([], $this->journal->entries);
    }

    public function testAMissingFileIsAConflictWithoutAnyWrite(): void
    {
        unset($this->storage->files['logos/logo.png']);

        $this->expectException(MissingMediaFileException::class);

        try {
            ($this->handler)($this->command(baseName: 'brand'));
        } finally {
            self::assertSame([], $this->journal->entries);
        }
    }

    public function testMovingToAFolderWhoseDirectoryIsABrokenLinkIsAConflictWithoutAnyWrite(): void
    {
        $this->storage->danglingDirectoryLinks['icons'] = true;

        try {
            ($this->handler)($this->command(folderId: self::ICONS));
            self::fail('A conflict was expected.');
        } catch (MissingMediaDirectoryException $exception) {
            self::assertSame(['id' => self::ICONS], $exception->criteria);
        }

        self::assertSame([], $this->journal->entries);
        self::assertSame(['logos/logo.png' => 'bytes'], $this->storage->files);
    }

    public function testMovingToAFolderWhoseDirectoryIsALinkMovesTheFileThroughIt(): void
    {
        $this->storage->linkedDirectories['icons'] = true;

        ($this->handler)($this->command(folderId: self::ICONS));

        self::assertSame(['db:update:40', 'disk:move:logos/logo.png>icons/logo.png'], $this->journal->entries);
    }

    public function testRenamingInAFolderWhoseDirectoryIsABrokenLinkIsAMissingFile(): void
    {
        $this->storage->danglingDirectoryLinks['logos'] = true;
        unset($this->storage->files['logos/logo.png']);

        $this->expectException(MissingMediaFileException::class);

        ($this->handler)($this->command(baseName: 'brand'));
    }

    public function testAnImageLinkedToSeveralFoldersIsNotRenamed(): void
    {
        $this->mediaRepository->extraLinks[self::IMAGE_ID] = [9];

        try {
            ($this->handler)($this->command(baseName: 'brand'));
            self::fail('A shared image must not be renamed.');
        } catch (SharedMediaImageException $exception) {
            self::assertSame(40910, $exception->getCode());
        }

        self::assertSame([], $this->journal->entries);
        self::assertSame(['logos/logo.png' => 'bytes'], $this->storage->files);
    }

    public function testAnImageLinkedToSeveralFoldersIsMovedByItsOwnLink(): void
    {
        $this->mediaRepository->extraLinks[self::IMAGE_ID] = [9];

        ($this->handler)($this->command(folderId: self::ICONS));

        self::assertSame([self::LOGOS], $this->mediaRepository->updatedFrom, 'Only the link it was read through moves.');
        self::assertSame(['db:update:40', 'disk:move:logos/logo.png>icons/logo.png'], $this->journal->entries);
    }

    public function testMovingAnImageIntoAnotherFolderItIsLinkedToIsAConflictWithoutAnyWrite(): void
    {
        $this->mediaRepository->extraLinks[self::IMAGE_ID] = [self::ICONS];

        $this->expectException(SharedMediaImageException::class);

        try {
            ($this->handler)($this->command(folderId: self::ICONS));
        } finally {
            self::assertSame([], $this->journal->entries);
        }
    }

    public function testACommentOfAnImageLinkedToSeveralFoldersMovesNoLink(): void
    {
        $this->mediaRepository->extraLinks[self::IMAGE_ID] = [9];

        ($this->handler)($this->command(comment: 'Brand'));

        self::assertSame([self::LOGOS], $this->mediaRepository->updatedFrom);
        self::assertSame(['db:update:40'], $this->journal->entries);
    }

    public function testAnImageStoredUnderAPathCannotBeRenamedNorMovedButCanBeCommented(): void
    {
        $this->storeImage(77, '../escape.png', self::LOGOS, 'logos');

        try {
            ($this->handler)($this->command(baseName: 'brand', id: 77));
            self::fail('The rename must be refused.');
        } catch (UnmovableMediaException) {
            self::assertSame([], $this->mediaRepository->updated);
        }

        ($this->handler)($this->command(comment: 'Kept', id: 77));

        self::assertSame([77], $this->mediaRepository->updated);
        self::assertSame([], array_filter($this->storage->calls, static fn (string $call): bool => str_starts_with($call, 'move:')));
    }

    private function image(): Media
    {
        $media = $this->mediaRepository->find(self::IMAGE_ID);
        self::assertInstanceOf(Media::class, $media);

        return $media;
    }

    private function storeImage(int $id, string $filename, int $folderId, string $folderName, ?string $comment = null, bool $inRestrictedScope = true): void
    {
        $this->mediaRepository->store(
            new Media(new MediaId($id), new MediaName($filename), new MediaDirectory($folderName), new MediaDirectoryId($folderId), $comment),
            $inRestrictedScope,
        );
    }

    private function command(
        NoValue|string $baseName = new NoValue(),
        NoValue|int $folderId = new NoValue(),
        NoValue|string|null $comment = new NoValue(),
        int $id = self::IMAGE_ID,
        ?ActingUser $actor = null,
    ): UpdateMediaCommand {
        return new UpdateMediaCommand(
            id: new MediaId($id),
            baseName: $baseName,
            folderId: is_int($folderId) ? new MediaDirectoryId($folderId) : $folderId,
            comment: $comment,
            actor: $actor ?? TestActingUsers::restricted(7),
        );
    }
}
