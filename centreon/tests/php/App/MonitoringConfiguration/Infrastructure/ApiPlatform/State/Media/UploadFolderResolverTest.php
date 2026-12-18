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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media;

use App\MonitoringConfiguration\Application\Command\CreateMediaFolderCommand;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Exception\MediaDirectoryOnDiskException;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\ReservedMediaFolderNameException;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\UploadFolderResolver;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFolderRepository;
use Tests\App\Shared\Double\CommandBusSpy;

final class UploadFolderResolverTest extends TestCase
{
    private CommandBusSpy $commandBus;

    private FakeMediaFolderRepository $folders;

    private UploadFolderResolver $resolver;

    protected function setUp(): void
    {
        $this->commandBus = new CommandBusSpy();
        $this->folders = new FakeMediaFolderRepository();
        $this->resolver = new UploadFolderResolver($this->commandBus, $this->folders, attempts: 3, delayMicroseconds: 0);
    }

    public function testAnExistingFolderIsUsedWithoutCreatingOne(): void
    {
        $this->folders->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('logos')));

        self::assertSame(3, $this->resolver->resolve(new MediaDirectory('Logos'))->value);
        self::assertSame([], $this->commandBus->executed);
    }

    public function testAMissingFolderIsCreated(): void
    {
        $this->commandBus->result = new MediaFolder(new MediaDirectoryId(9), new MediaDirectory('brand'));

        self::assertSame(9, $this->resolver->resolve(new MediaDirectory('brand'))->value);
        self::assertEquals([new CreateMediaFolderCommand(new MediaDirectory('brand'), null)], $this->commandBus->executed);
    }

    public function testAFolderAConcurrentUploadCreatesIsFoundOnALaterLookUp(): void
    {
        $this->folders->store(new MediaFolder(new MediaDirectoryId(5), new MediaDirectory('brand')));
        // missed by the first look-up and by the first wait, as long as the other upload has not committed
        $this->folders->hiddenFromLookups = 2;

        $this->commandBus->exception = new MediaFolderAlreadyExistsException(new MediaDirectory('brand'));

        self::assertSame(5, $this->resolver->resolve(new MediaDirectory('brand'))->value);
    }

    public function testALoserFindingTheWinnersDirectoryOnDiskGetsTheWinnersFolderOnceCommitted(): void
    {
        $this->folders->store(new MediaFolder(new MediaDirectoryId(6), new MediaDirectory('brand')));
        $this->folders->hiddenFromLookups = 2;

        $this->commandBus->exception = new MediaDirectoryOnDiskException(new MediaDirectory('brand'));

        self::assertSame(6, $this->resolver->resolve(new MediaDirectory('brand'))->value);
    }

    public function testAFolderThatShowsLaterButIsASystemOneIsReservedOnTheFolderNameField(): void
    {
        $this->folders->store(new MediaFolder(new MediaDirectoryId(2), new MediaDirectory('dashboards')));
        $this->folders->hiddenFromLookups = 1;

        $this->commandBus->exception = new MediaFolderAlreadyExistsException(new MediaDirectory('Dashboards'));

        try {
            $this->resolver->resolve(new MediaDirectory('Dashboards'));
            self::fail('A system folder must be refused.');
        } catch (ReservedMediaFolderNameException $exception) {
            self::assertSame(['folderName' => 'dashboards'], $exception->criteria);
        }
    }

    public function testAFolderThatNeverShowsLetsTheConflictThrough(): void
    {
        $conflict = new MediaFolderAlreadyExistsException(new MediaDirectory('cisco'));
        $this->commandBus->exception = $conflict;

        try {
            $this->resolver->resolve(new MediaDirectory('cisco'));
            self::fail('The conflict must be let through.');
        } catch (MediaFolderAlreadyExistsException $exception) {
            self::assertSame($conflict, $exception);
        }
    }

    public function testADirectoryOnlyOnDiskAnswersOnTheFolderNameField(): void
    {
        $this->commandBus->exception = new MediaDirectoryOnDiskException(new MediaDirectory('stray'));

        try {
            $this->resolver->resolve(new MediaDirectory('stray'));
            self::fail('The directory must be refused.');
        } catch (MediaDirectoryOnDiskException $exception) {
            self::assertSame(['folderName' => 'stray'], $exception->criteria);
        }
    }

    public function testANameDifferingByCaseFromASystemFolderIsReserved(): void
    {
        $this->folders->store(new MediaFolder(new MediaDirectoryId(2), new MediaDirectory('dashboards')));

        $this->expectException(ReservedMediaFolderNameException::class);

        $this->resolver->resolve(new MediaDirectory('Dashboards'));
    }
}
