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

use App\MonitoringConfiguration\Application\Command\DeleteMediaFolderCommand;
use App\MonitoringConfiguration\Application\Command\DeleteMediaFolderCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\MediaStorageFailedException;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFileStorage;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFolderRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\OperationJournal;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class DeleteMediaFolderCommandHandlerTest extends TestCase
{
    private FakeMediaFolderRepository $folderRepository;

    private FakeMediaFileStorage $storage;

    private OperationJournal $journal;

    private DeleteMediaFolderCommandHandler $handler;

    protected function setUp(): void
    {
        $this->journal = new OperationJournal();
        $this->folderRepository = new FakeMediaFolderRepository();
        $this->folderRepository->journal = $this->journal;

        $this->storage = new FakeMediaFileStorage();
        $this->storage->journal = $this->journal;

        $this->handler = new DeleteMediaFolderCommandHandler($this->folderRepository, $this->storage);
    }

    public function testItDeletesTheFolderWithItsImagesThenItsDirectory(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('logos')));
        $this->storage->addFile('logos', 'logo.png', 'bytes');
        $this->storage->addFile('icons', 'ping.png', 'bytes');

        ($this->handler)(new DeleteMediaFolderCommand(new MediaDirectoryId(3), TestActingUsers::unrestricted()));

        self::assertNull($this->folderRepository->find(3));
        self::assertSame(['icons/ping.png' => 'bytes'], $this->storage->files);
        self::assertSame(['db:lock-folder:3', 'db:delete-folder:3', 'disk:deleteDirectory:logos'], $this->journal->entries);
    }

    public function testAFolderOutOfTheActorsFoldersIsNotFoundAndKept(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('logos')), inRestrictedScope: false);

        $this->expectException(MediaFolderNotFoundException::class);

        try {
            ($this->handler)(new DeleteMediaFolderCommand(new MediaDirectoryId(3), TestActingUsers::restricted(7)));
        } finally {
            self::assertNotNull($this->folderRepository->find(3));
            self::assertSame(['db:lock-folder:3'], $this->journal->entries, 'Nothing but the lock.');
        }
    }

    public function testASystemFolderIsNotFoundAndKept(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('centreon-map')));

        $this->expectException(MediaFolderNotFoundException::class);

        try {
            ($this->handler)(new DeleteMediaFolderCommand(new MediaDirectoryId(3), TestActingUsers::unrestricted()));
        } finally {
            self::assertNotNull($this->folderRepository->find(3));
            self::assertSame(['db:lock-folder:3'], $this->journal->entries, 'Nothing but the lock.');
        }
    }

    public function testADatabaseFailureKeepsTheDirectory(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('logos')));
        $this->folderRepository->writeFailure = new \RuntimeException('Database down');

        $this->expectExceptionMessage('Database down');

        try {
            ($this->handler)(new DeleteMediaFolderCommand(new MediaDirectoryId(3), TestActingUsers::unrestricted()));
        } finally {
            self::assertSame([], $this->storage->calls);
        }
    }

    public function testAFailedDirectoryDeletionIsLetThroughSoThatTheBusRollsTheDatabaseBack(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('logos')));
        $this->storage->failures['deleteDirectory'] = new MediaStorageFailedException('cannot be deleted');

        $this->expectException(MediaStorageFailedException::class);

        try {
            ($this->handler)(new DeleteMediaFolderCommand(new MediaDirectoryId(3), TestActingUsers::unrestricted()));
        } finally {
            self::assertSame(['db:lock-folder:3', 'db:delete-folder:3', 'disk:deleteDirectory:logos'], $this->journal->entries);
        }
    }
}
