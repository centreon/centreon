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

use App\MonitoringConfiguration\Application\Command\UpdateMediaFolderCommand;
use App\MonitoringConfiguration\Application\Command\UpdateMediaFolderCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Exception\MediaDirectoryOnDiskException;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\MediaStorageFailedException;
use App\MonitoringConfiguration\Domain\Exception\MissingMediaDirectoryException;
use App\MonitoringConfiguration\Domain\Exception\ReservedMediaFolderNameException;
use App\MonitoringConfiguration\Domain\Exception\SharedMediaDirectoryException;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\NoValue;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFileStorage;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFolderRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\OperationJournal;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class UpdateMediaFolderCommandHandlerTest extends TestCase
{
    private const FOLDER_ID = 3;

    private FakeMediaFolderRepository $folderRepository;

    private FakeMediaFileStorage $storage;

    private OperationJournal $journal;

    private UpdateMediaFolderCommandHandler $handler;

    protected function setUp(): void
    {
        $this->journal = new OperationJournal();
        $this->folderRepository = new FakeMediaFolderRepository();
        $this->folderRepository->journal = $this->journal;

        $this->storage = new FakeMediaFileStorage();
        $this->storage->journal = $this->journal;

        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(self::FOLDER_ID), new MediaDirectory('logos'), 'Brands'));
        $this->storage->addFile('logos', 'logo.png', 'bytes');

        $this->handler = new UpdateMediaFolderCommandHandler($this->folderRepository, $this->storage);
    }

    public function testRenamingRenamesTheDirectoryLastAndKeepsItsImages(): void
    {
        ($this->handler)($this->command(name: 'brands'));

        self::assertSame('brands', $this->folder()->name->value);
        self::assertSame('Brands', $this->folder()->comment);
        self::assertSame(['brands/logo.png' => 'bytes'], $this->storage->files);
        self::assertSame(['db:update-folder:3', 'disk:renameDirectory:logos>brands'], $this->journal->entries);
    }

    public function testRenamingToTheSameNameWithAnotherCaseIsAllowed(): void
    {
        ($this->handler)($this->command(name: 'Logos'));

        self::assertSame('Logos', $this->folder()->name->value);
        self::assertSame(['db:update-folder:3', 'disk:renameDirectory:logos>Logos'], $this->journal->entries);
    }

    public function testRenamingToItsOwnNameRenamesNothing(): void
    {
        ($this->handler)($this->command(name: 'logos'));

        self::assertSame(['db:update-folder:3'], $this->journal->entries);
    }

    public function testACommentAloneLeavesTheDirectory(): void
    {
        ($this->handler)($this->command(comment: 'Logos of the brands'));

        self::assertSame('Logos of the brands', $this->folder()->comment);
        self::assertSame(['db:update-folder:3'], $this->journal->entries);
    }

    public function testANullCommentClearsIt(): void
    {
        ($this->handler)($this->command(comment: null));

        self::assertNull($this->folder()->comment);
    }

    public function testASystemFolderNameIsReservedAsTheNameField(): void
    {
        try {
            ($this->handler)($this->command(name: 'ppm'));
            self::fail('The name should be reserved.');
        } catch (ReservedMediaFolderNameException $exception) {
            self::assertSame(['name' => 'ppm'], $exception->criteria);
        }

        self::assertSame([], $this->journal->entries);
    }

    public function testANameOfAnotherFolderIsAConflict(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(4), new MediaDirectory('icons')));

        $this->expectException(MediaFolderAlreadyExistsException::class);

        try {
            ($this->handler)($this->command(name: 'ICONS'));
        } finally {
            self::assertSame([], $this->journal->entries);
        }
    }

    public function testAFolderOutOfTheActorsFoldersIsNotFound(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(8), new MediaDirectory('private')), inRestrictedScope: false);

        try {
            ($this->handler)($this->command(name: 'other', id: 8));
            self::fail('The folder should not be found.');
        } catch (MediaFolderNotFoundException $exception) {
            self::assertSame(['id' => 8], $exception->criteria);
        }

        self::assertSame([], $this->journal->entries);
    }

    public function testASystemFolderIsNotFound(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(9), new MediaDirectory('dashboards')));

        $this->expectException(MediaFolderNotFoundException::class);

        ($this->handler)($this->command(comment: 'x', id: 9, actor: TestActingUsers::unrestricted()));
    }

    public function testADatabaseFailureLeavesTheDirectory(): void
    {
        $this->folderRepository->writeFailure = new \RuntimeException('Database down');

        $this->expectExceptionMessage('Database down');

        try {
            ($this->handler)($this->command(name: 'brands'));
        } finally {
            self::assertSame([], $this->storage->calls);
        }
    }

    public function testADirectoryOfTheNewNameIsAConflictLetThroughSoThatTheBusRollsTheDatabaseBack(): void
    {
        $this->storage->directories['brands'] = true;

        $this->expectException(MediaDirectoryOnDiskException::class);

        try {
            ($this->handler)($this->command(name: 'brands'));
        } finally {
            self::assertSame(['db:update-folder:3', 'disk:renameDirectory:logos>brands'], $this->journal->entries);
        }
    }

    public function testAFailedRenameIsLetThrough(): void
    {
        $this->storage->failures['renameDirectory'] = new MediaStorageFailedException('cannot be renamed');

        $this->expectException(MediaStorageFailedException::class);

        ($this->handler)($this->command(name: 'brands'));
    }

    public function testItLocksTheFolderBeforeReadingIt(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('logos')));
        $this->journal->withLocksAndReads = true;

        ($this->handler)(new UpdateMediaFolderCommand(new MediaDirectoryId(3), new NoValue(), 'Brand', TestActingUsers::unrestricted()));

        self::assertSame(['db:lock-folder:3', 'read:folder:3'], array_slice($this->journal->entries, 0, 2));
        self::assertSame([3], $this->folderRepository->lockingReads, 'The folder is read for an update.');
    }

    public function testARenameLocksEveryFolderBeforeCheckingTheName(): void
    {
        $this->journal->withLocksAndReads = true;

        ($this->handler)($this->command(name: 'brands'));

        self::assertSame(['db:lock-all-folders', 'read:folder:3', 'read:folder-name-taken:brands'], array_slice($this->journal->entries, 0, 3));
        self::assertSame([], $this->folderRepository->locked, 'Every folder is locked at once, not this one first.');
    }

    public function testRenamingAFolderWhoseDirectoryIsABrokenLinkIsRefusedWithAMessageSayingSo(): void
    {
        $this->storage->danglingDirectoryLinks['logos'] = true;

        try {
            ($this->handler)($this->command(name: 'brands'));
            self::fail('A directory behind a broken link must not be renamed.');
        } catch (MissingMediaDirectoryException $exception) {
            self::assertSame('The directory of this folder is a link that leads to no reachable directory, such as a disk not mounted: restore what it points to, or remove the link.', $exception->getMessage());
            self::assertSame(40906, $exception->getCode());
        }

        self::assertSame([], $this->folderRepository->updated);
        self::assertSame([], $this->storage->calls);
    }

    public function testRenamingAFolderWhoseDirectoryIsMissingIsAConflictWithoutAnyWrite(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('logos')));
        unset($this->storage->directories['logos']);

        $this->expectException(MissingMediaDirectoryException::class);

        try {
            ($this->handler)(new UpdateMediaFolderCommand(new MediaDirectoryId(3), new MediaDirectory('brand'), new NoValue(), TestActingUsers::unrestricted()));
        } finally {
            self::assertSame([], $this->folderRepository->updated);
            self::assertSame([], $this->storage->calls);
        }
    }

    public function testRenamingAFolderWhoseDirectoryIsALinkIsRefusedWithAMessageSayingSo(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('logos')));
        $this->storage->linkedDirectories['logos'] = true;

        try {
            ($this->handler)(new UpdateMediaFolderCommand(new MediaDirectoryId(3), new MediaDirectory('brand'), new NoValue(), TestActingUsers::unrestricted()));
            self::fail('A linked directory must not be renamed.');
        } catch (MissingMediaDirectoryException $exception) {
            self::assertSame('The directory of this folder is a link to another place: it cannot be renamed from here.', $exception->getMessage());
            self::assertSame(40906, $exception->getCode());
        }

        self::assertSame([], $this->folderRepository->updated);
        self::assertSame([], $this->storage->calls);
    }

    public function testANameOfAnotherFolderIsAConflictEvenWhenItIsTheDirectoryOfThisOne(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(self::FOLDER_ID), new MediaDirectory('Brand_logos'), null, new MediaDirectory('icons')));
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(4), new MediaDirectory('icons'), null, new MediaDirectory('icons_v1')));

        $this->expectException(MediaFolderAlreadyExistsException::class);

        try {
            ($this->handler)($this->command(name: 'icons'));
        } finally {
            self::assertSame([], $this->journal->entries);
        }
    }

    public function testALegacyFolderCanTakeTheNameOfItsOwnDirectory(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(self::FOLDER_ID), new MediaDirectory('Brand_logos'), null, new MediaDirectory('logos')));

        ($this->handler)($this->command(name: 'logos'));

        self::assertSame('logos', $this->folder()->name->value);
        self::assertSame(['db:update-folder:3'], $this->journal->entries);
    }

    public function testANameTakenByALegacyFolderThatCannotBeShownIsAConflict(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('logos')));
        $this->folderRepository->unbuildableNames = ['cisco'];

        $this->expectException(MediaFolderAlreadyExistsException::class);

        ($this->handler)(new UpdateMediaFolderCommand(new MediaDirectoryId(3), new MediaDirectory('Cisco'), new NoValue(), TestActingUsers::unrestricted()));
    }

    public function testRenamingAFolderSharingItsDirectoryIsRefused(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('logos')));
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(8), new MediaDirectory('Logos_old'), null, new MediaDirectory('logos')));

        $this->expectException(SharedMediaDirectoryException::class);

        try {
            ($this->handler)(new UpdateMediaFolderCommand(new MediaDirectoryId(3), new MediaDirectory('brand'), new NoValue(), TestActingUsers::unrestricted()));
        } finally {
            self::assertSame([], $this->folderRepository->updated);
            self::assertSame([], $this->storage->calls);
        }
    }

    public function testCommentingAFolderSharingItsDirectoryIsAllowed(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('logos')));
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(8), new MediaDirectory('Logos_old'), null, new MediaDirectory('logos')));

        ($this->handler)(new UpdateMediaFolderCommand(new MediaDirectoryId(3), new NoValue(), 'Brand', TestActingUsers::unrestricted()));

        self::assertSame([3], $this->folderRepository->updated);
        self::assertSame([], $this->storage->calls);
    }

    private function folder(): MediaFolder
    {
        $folder = $this->folderRepository->find(self::FOLDER_ID);
        self::assertInstanceOf(MediaFolder::class, $folder);

        return $folder;
    }

    private function command(
        NoValue|string $name = new NoValue(),
        NoValue|string|null $comment = new NoValue(),
        int $id = self::FOLDER_ID,
        ?ActingUser $actor = null,
    ): UpdateMediaFolderCommand {
        return new UpdateMediaFolderCommand(
            id: new MediaDirectoryId($id),
            name: is_string($name) ? new MediaDirectory($name) : $name,
            comment: $comment,
            actor: $actor ?? TestActingUsers::restricted(7),
        );
    }
}
