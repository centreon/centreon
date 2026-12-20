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

use App\MonitoringConfiguration\Application\Command\DeleteMediaCommand;
use App\MonitoringConfiguration\Application\Command\DeleteMediaCommandHandler;
use App\MonitoringConfiguration\Application\Service\MediaFolderLocks;
use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Exception\MediaMovedMeanwhileException;
use App\MonitoringConfiguration\Domain\Exception\MediaNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\MediaStorageFailedException;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFileStorage;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFolderRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\OperationJournal;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class DeleteMediaCommandHandlerTest extends TestCase
{
    private FakeMediaRepository $mediaRepository;

    private FakeMediaFileStorage $storage;

    private FakeMediaFolderRepository $folderRepository;

    private OperationJournal $journal;

    private DeleteMediaCommandHandler $handler;

    protected function setUp(): void
    {
        $this->journal = new OperationJournal();
        $this->mediaRepository = new FakeMediaRepository();
        $this->mediaRepository->journal = $this->journal;

        $this->storage = new FakeMediaFileStorage();
        $this->storage->journal = $this->journal;

        $this->folderRepository = new FakeMediaFolderRepository();
        $this->folderRepository->journal = $this->journal;

        $this->handler = new DeleteMediaCommandHandler($this->mediaRepository, $this->storage, new MediaFolderLocks($this->mediaRepository, $this->folderRepository));
    }

    public function testItDeletesTheImageThenItsFile(): void
    {
        $this->store(40, 'logos');
        $this->storage->addFile('logos', 'logo.png', 'bytes');

        ($this->handler)(new DeleteMediaCommand(new MediaId(40), TestActingUsers::restricted(7)));

        self::assertNull($this->mediaRepository->find(40));
        self::assertSame([], $this->storage->files);
        self::assertSame(['db:delete:40', 'disk:delete:logos/logo.png'], $this->journal->entries);
    }

    public function testAnImageLinkedToSeveralFoldersLosesOnlyTheLinkItWasReachedThroughAndItsFile(): void
    {
        $this->store(40, 'logos');
        $this->mediaRepository->extraLinks[40] = [9];
        $this->storage->addFile('logos', 'logo.png', 'bytes');
        $this->storage->addFile('icons', 'logo.png', 'other bytes');

        ($this->handler)(new DeleteMediaCommand(new MediaId(40), TestActingUsers::restricted(7)));

        self::assertSame([], $this->mediaRepository->deleted, 'The image stays in its other folder.');
        self::assertSame(['icons/logo.png' => 'other bytes'], $this->storage->files);
        self::assertSame(['db:unlink:40/3', 'disk:delete:logos/logo.png'], $this->journal->entries);
    }

    public function testItLocksTheFolderOfTheImageBeforeReadingIt(): void
    {
        $this->store(40, 'logos');
        $this->storage->addFile('logos', 'logo.png', 'bytes');
        $this->journal->withLocksAndReads = true;

        ($this->handler)(new DeleteMediaCommand(new MediaId(40), TestActingUsers::restricted(7)));

        self::assertSame(['read:folder-of:40', 'db:lock-folder:3', 'read:media:40'], array_slice($this->journal->entries, 0, 3));
    }

    public function testAnImageMovedByAnotherWriteBeforeTheLockIsKept(): void
    {
        $this->store(40, 'logos');
        $this->storage->addFile('logos', 'logo.png', 'bytes');
        $this->mediaRepository->afterFolderLookup = static function (FakeMediaRepository $repository): void {
            $repository->store(new Media(new MediaId(40), new MediaName('logo.png'), new MediaDirectory('icons'), new MediaDirectoryId(4)));
        };

        $this->expectException(MediaMovedMeanwhileException::class);

        try {
            ($this->handler)(new DeleteMediaCommand(new MediaId(40), TestActingUsers::restricted(7)));
        } finally {
            self::assertNotNull($this->mediaRepository->find(40));
            self::assertSame([], $this->journal->entries);
        }
    }

    public function testAnImageOutOfTheActorsFoldersIsNotFoundAndKept(): void
    {
        $this->store(40, 'logos', inRestrictedScope: false);

        try {
            ($this->handler)(new DeleteMediaCommand(new MediaId(40), TestActingUsers::restricted(7)));
            self::fail('The image should not be found.');
        } catch (MediaNotFoundException $exception) {
            self::assertSame(['id' => 40], $exception->criteria);
        }

        self::assertNotNull($this->mediaRepository->find(40));
        self::assertSame([], $this->journal->entries);
    }

    public function testAnUnrestrictedActorDeletesAnImageOfAnyUserFolder(): void
    {
        $this->store(40, 'logos', inRestrictedScope: false);

        ($this->handler)(new DeleteMediaCommand(new MediaId(40), TestActingUsers::unrestricted()));

        self::assertNull($this->mediaRepository->find(40));
    }

    public function testAnImageOfASystemFolderIsNotFoundAndKept(): void
    {
        $this->store(40, 'dashboards');

        $this->expectException(MediaNotFoundException::class);

        try {
            ($this->handler)(new DeleteMediaCommand(new MediaId(40), TestActingUsers::unrestricted()));
        } finally {
            self::assertNotNull($this->mediaRepository->find(40));
            self::assertSame([], $this->journal->entries);
        }
    }

    public function testAnUnknownImageIsNotFound(): void
    {
        $this->expectException(MediaNotFoundException::class);

        ($this->handler)(new DeleteMediaCommand(new MediaId(999), TestActingUsers::unrestricted()));
    }

    public function testADatabaseFailureKeepsTheFile(): void
    {
        $this->store(40, 'logos');
        $this->storage->addFile('logos', 'logo.png', 'bytes');
        $this->mediaRepository->writeFailure = new \RuntimeException('Database down');

        $this->expectExceptionMessage('Database down');

        try {
            ($this->handler)(new DeleteMediaCommand(new MediaId(40), TestActingUsers::restricted(7)));
        } finally {
            self::assertSame(['logos/logo.png' => 'bytes'], $this->storage->files);
        }
    }

    public function testAFailedFileDeletionIsLetThroughSoThatTheBusRollsTheDatabaseBack(): void
    {
        $this->store(40, 'logos');
        $this->storage->failures['delete'] = new MediaStorageFailedException('cannot be deleted');

        $this->expectException(MediaStorageFailedException::class);

        try {
            ($this->handler)(new DeleteMediaCommand(new MediaId(40), TestActingUsers::restricted(7)));
        } finally {
            self::assertSame(['db:delete:40', 'disk:delete:logos/logo.png'], $this->journal->entries);
        }
    }

    public function testAnImageWhoseStoredNameHoldsAPathIsDeletedWithoutTouchingAnyFile(): void
    {
        $this->mediaRepository->store(new Media(new MediaId(41), new MediaName('../secret.png'), new MediaDirectory('logos'), new MediaDirectoryId(3)));
        $this->storage->addFile('logos', 'secret.png', 'bytes');

        ($this->handler)(new DeleteMediaCommand(new MediaId(41), TestActingUsers::restricted(7)));

        self::assertNull($this->mediaRepository->find(41));
        self::assertSame(['logos/secret.png' => 'bytes'], $this->storage->files);
        self::assertContains('delete-skipped:logos/../secret.png', $this->storage->calls);
    }

    private function store(int $id, string $folderName, bool $inRestrictedScope = true): void
    {
        $this->mediaRepository->store(
            new Media(new MediaId($id), new MediaName('logo.png'), new MediaDirectory($folderName), new MediaDirectoryId(3)),
            $inRestrictedScope,
        );
    }
}
