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

use App\MonitoringConfiguration\Application\Command\CreateMediaFolderCommand;
use App\MonitoringConfiguration\Application\Command\CreateMediaFolderCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Exception\MediaDirectoryOnDiskException;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\MediaStorageFailedException;
use App\MonitoringConfiguration\Domain\Exception\ReservedMediaFolderNameException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFileStorage;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFolderRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\OperationJournal;

final class CreateMediaFolderCommandHandlerTest extends TestCase
{
    private FakeMediaFolderRepository $folderRepository;

    private FakeMediaFileStorage $storage;

    private OperationJournal $journal;

    private CreateMediaFolderCommandHandler $handler;

    protected function setUp(): void
    {
        $this->journal = new OperationJournal();
        $this->folderRepository = new FakeMediaFolderRepository();
        $this->folderRepository->journal = $this->journal;

        $this->storage = new FakeMediaFileStorage();
        $this->storage->journal = $this->journal;

        $this->handler = new CreateMediaFolderCommandHandler($this->folderRepository, $this->storage);
    }

    public function testItRegistersTheFolderThenCreatesItsDirectory(): void
    {
        $folder = ($this->handler)(new CreateMediaFolderCommand(new MediaDirectory('logos'), 'Brands'));

        self::assertSame('logos', $folder->name->value);
        self::assertSame('Brands', $folder->comment);
        self::assertSame($folder, $this->folderRepository->find($folder->id()->value));
        self::assertSame(['logos' => true], $this->storage->directories);
        self::assertSame(['db:add-folder:logos', 'disk:createDirectory:logos'], $this->journal->entries);
    }

    public function testItLocksEveryFolderBeforeCheckingTheName(): void
    {
        $this->journal->withLocksAndReads = true;

        ($this->handler)(new CreateMediaFolderCommand(new MediaDirectory('logos'), null));

        self::assertSame(
            ['db:lock-all-folders', 'read:folder-name-taken:logos', 'db:add-folder:logos', 'disk:createDirectory:logos'],
            $this->journal->entries,
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideSystemFolders(): iterable
    {
        yield 'Map' => ['centreon-map'];

        yield 'dashboards' => ['dashboards'];

        yield 'PPM' => ['ppm'];
    }

    #[DataProvider('provideSystemFolders')]
    public function testASystemFolderNameIsReservedAsTheNameField(string $name): void
    {
        try {
            ($this->handler)(new CreateMediaFolderCommand(new MediaDirectory($name), null));
            self::fail('The name should be reserved.');
        } catch (ReservedMediaFolderNameException $exception) {
            self::assertSame(['name' => $name], $exception->criteria);
        }

        self::assertSame([], $this->journal->entries);
    }

    public function testAnExistingFolderIsAConflict(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('Logos')));

        $this->expectException(MediaFolderAlreadyExistsException::class);

        try {
            ($this->handler)(new CreateMediaFolderCommand(new MediaDirectory('logos'), null));
        } finally {
            self::assertSame([], $this->journal->entries);
        }
    }

    public function testADirectoryLeftOnDiskIsAConflictLetThroughSoThatTheBusRollsTheDatabaseBack(): void
    {
        $this->storage->directories['logos'] = true;

        $this->expectException(MediaDirectoryOnDiskException::class);

        try {
            ($this->handler)(new CreateMediaFolderCommand(new MediaDirectory('logos'), null));
        } finally {
            self::assertSame(['db:add-folder:logos', 'disk:createDirectory:logos'], $this->journal->entries);
        }
    }

    public function testADatabaseFailureCreatesNoDirectory(): void
    {
        $this->folderRepository->writeFailure = new \RuntimeException('Database down');

        $this->expectExceptionMessage('Database down');

        try {
            ($this->handler)(new CreateMediaFolderCommand(new MediaDirectory('logos'), null));
        } finally {
            self::assertSame([], $this->storage->calls);
        }
    }

    public function testAFailedDirectoryCreationIsLetThrough(): void
    {
        $this->storage->failures['createDirectory'] = new MediaStorageFailedException('cannot be created');

        $this->expectException(MediaStorageFailedException::class);

        ($this->handler)(new CreateMediaFolderCommand(new MediaDirectory('logos'), null));
    }

    public function testANameTakenByALegacyFolderThatCannotBeShownIsAConflict(): void
    {
        $this->folderRepository->unbuildableNames = ['cisco'];

        $this->expectException(MediaFolderAlreadyExistsException::class);

        ($this->handler)(new CreateMediaFolderCommand(new MediaDirectory('Cisco'), null));
    }
}
