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

namespace Tests\App\MonitoringConfiguration\Application\Service;

use App\MonitoringConfiguration\Application\Service\MediaFolderLocks;
use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Exception\MediaMovedMeanwhileException;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFolderRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\OperationJournal;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class MediaFolderLocksTest extends TestCase
{
    private OperationJournal $journal;

    private FakeMediaRepository $media;

    private FakeMediaFolderRepository $folders;

    private MediaFolderLocks $locks;

    protected function setUp(): void
    {
        $this->journal = new OperationJournal();
        $this->journal->withLocksAndReads = true;

        $this->media = new FakeMediaRepository();
        $this->media->journal = $this->journal;

        $this->folders = new FakeMediaFolderRepository();
        $this->folders->journal = $this->journal;

        $this->locks = new MediaFolderLocks($this->media, $this->folders);
        $this->media->store(new Media(new MediaId(40), new MediaName('logo.png'), new MediaDirectory('logos'), new MediaDirectoryId(7)));
    }

    public function testItLocksEveryFolderOnceInAscendingOrderThenReadsTheImage(): void
    {
        $media = $this->locks->lockAndFindMedia(new MediaId(40), TestActingUsers::unrestricted(), [new MediaDirectoryId(3), new MediaDirectoryId(7)]);

        self::assertSame(40, $media?->id()->value);
        self::assertSame(['read:folder-of:40', 'db:lock-folder:3', 'db:lock-folder:7', 'read:media:40'], $this->journal->entries);
        self::assertSame([40], $this->media->lockingReads, 'The image is read for an update.');
    }

    public function testAnImageLegacyLinkedToSeveralFoldersHasEachOfThemLockedInAscendingOrder(): void
    {
        $this->media->extraLinks[40] = [12, 2];

        $media = $this->locks->lockAndFindMedia(new MediaId(40), TestActingUsers::unrestricted(), [new MediaDirectoryId(9)]);

        self::assertSame(40, $media?->id()->value);
        self::assertSame(['read:folder-of:40', 'db:lock-folder:2', 'db:lock-folder:7', 'db:lock-folder:9', 'db:lock-folder:12', 'read:media:40'], $this->journal->entries);
    }

    public function testAnUnknownImageLocksNothing(): void
    {
        self::assertNull($this->locks->lockAndFindMedia(new MediaId(99), TestActingUsers::unrestricted()));
        self::assertSame(['read:folder-of:99'], $this->journal->entries);
    }

    public function testAnImageMovedBetweenTheLookUpAndTheLockIsRefused(): void
    {
        $this->media->afterFolderLookup = static function (FakeMediaRepository $repository): void {
            $repository->store(new Media(new MediaId(40), new MediaName('logo.png'), new MediaDirectory('icons'), new MediaDirectoryId(9)));
        };

        $this->expectException(MediaMovedMeanwhileException::class);
        $this->expectExceptionCode(40909);

        $this->locks->lockAndFindMedia(new MediaId(40), TestActingUsers::unrestricted());
    }
}
