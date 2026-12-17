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

use App\MonitoringConfiguration\Application\Command\SynchronizeMediaCommand;
use App\MonitoringConfiguration\Application\Command\SynchronizeMediaCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaSkippedFile;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaSynchronizationSummary;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Exception\MediaRootUnavailableException;
use App\MonitoringConfiguration\Domain\Exception\MediaStorageFailedException;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFileStorage;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFileValidator;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFolderRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\OperationJournal;

final class SynchronizeMediaCommandHandlerTest extends TestCase
{
    private FakeMediaRepository $mediaRepository;

    private FakeMediaFolderRepository $folderRepository;

    private FakeMediaFileStorage $storage;

    private FakeMediaFileValidator $validator;

    private SynchronizeMediaCommandHandler $handler;

    protected function setUp(): void
    {
        $this->mediaRepository = new FakeMediaRepository();
        $this->folderRepository = new FakeMediaFolderRepository();
        $this->storage = new FakeMediaFileStorage();
        $this->validator = new FakeMediaFileValidator();
        $this->handler = new SynchronizeMediaCommandHandler($this->mediaRepository, $this->folderRepository, $this->storage, $this->validator);
    }

    public function testNothingChangesWhenTheDiskAndTheDatabaseAgree(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storeImage(40, 3, 'logos', 'logo.png');
        $this->storage->addFile('logos', 'logo.png', 'bytes');

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertEquals(new MediaSynchronizationSummary(0, 0, 0), $summary);
        self::assertCount(1, $this->mediaRepository->all());
        self::assertSame([], $this->mediaRepository->deleted);
    }

    public function testItRegistersTheFoldersAndImagesFoundOnDisk(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storage->addFile('logos', 'new.png', 'png bytes');
        $this->storage->addFile('icons', 'ping.svg', 'svg bytes');
        $this->storage->directories['empty'] = true;

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertEquals(new MediaSynchronizationSummary(foldersAdded: 2, imagesAdded: 2, imagesRemoved: 0), $summary);
        self::assertSame(['empty', 'icons', 'logos'], $this->folderNames());
        self::assertSame(['icons/ping.svg', 'logos/new.png'], $this->imagePaths());
        $icons = $this->folderRepository->findOneByName(new MediaDirectory('icons'));
        self::assertNotNull($icons);
        $ping = $this->mediaRepository->findOneByName($icons->id(), new MediaName('ping.svg'));
        self::assertNotNull($ping);
        self::assertNull($ping->comment);
    }

    public function testTheSystemFoldersAreSynchronizedToo(): void
    {
        $this->storage->addFile('dashboards', 'thumbnail.png', 'bytes');

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(1, $summary->foldersAdded);
        self::assertSame(['dashboards/thumbnail.png'], $this->imagePaths());
    }

    public function testAFolderNamedWithDigitsOnlyIsRegistered(): void
    {
        $this->storage->addFile('2024', 'logo.png', 'bytes');

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(1, $summary->imagesAdded);
        self::assertSame(['2024/logo.png'], $this->imagePaths());
    }

    public function testADirectoryWhoseNameCannotNameAFolderIsSkippedWithItsFiles(): void
    {
        $this->storage->addFile('my logos', 'a.png', 'bytes');
        $this->storage->addFile('my logos', 'b.png', 'bytes');

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(2, $summary->filesSkipped);
        self::assertSame(['my logos/a.png: unsupported_folder_name', 'my logos/b.png: unsupported_folder_name'], self::skipped($summary));
        self::assertSame([], $this->folderNames());
    }

    public function testAFileWhoseNameAnUploadWouldNotProduceIsSkipped(): void
    {
        $this->storage->addFile('logos', 'my logo.png', 'bytes');
        $this->storage->addFile('logos', 'shell.php.png', 'bytes');
        $this->storage->addFile('logos', 'notes.txt', 'text');
        $this->storage->addFile('logos', 'ok.png', 'bytes');

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(1, $summary->imagesAdded);
        self::assertSame(3, $summary->filesSkipped);
        self::assertSame(
            ['logos/my logo.png: unsupported_file_name', 'logos/notes.txt: unsupported_file_name', 'logos/shell.php.png: unsupported_file_name'],
            self::skipped($summary),
        );
        self::assertSame(['logos/ok.png'], $this->imagePaths());
    }

    public function testAFileWhoseContentIsNotAValidImageIsSkippedAndLeftOnDisk(): void
    {
        $this->storage->addFile('logos', 'fake.png', '<?php echo 1;');
        $this->validator->invalidContents = ['<?php echo 1;'];

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(0, $summary->imagesAdded);
        self::assertSame(['logos/fake.png: invalid_content'], self::skipped($summary));
        self::assertSame('<?php echo 1;', $this->storage->files['logos/fake.png']);
        self::assertSame([], $this->imagePaths());
    }

    public function testAnSvgImageIsRewrittenSanitized(): void
    {
        $this->storage->addFile('logos', 'icon.svg', '<svg><script/></svg>');
        $this->validator->sanitized = ['<svg><script/></svg>' => '<svg/>'];

        ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame('<svg/>', $this->storage->files['logos/icon.svg']);
        self::assertSame(['write:logos/icon.svg'], $this->storage->calls);
    }

    public function testAValidImageIsNotRewritten(): void
    {
        $this->storage->addFile('logos', 'logo.png', 'bytes');

        ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame([], $this->storage->calls);
    }

    public function testTheImagesWhoseFileIsGoneAreForgotten(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storeFolder(10, 'dashboards');
        $this->storeImage(40, 3, 'logos', 'kept.png');
        $this->storeImage(41, 3, 'logos', 'gone.png');
        $this->storeImage(42, 10, 'dashboards', 'gone.png');
        $this->storage->addFile('logos', 'kept.png', 'bytes');

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(2, $summary->imagesRemoved);
        self::assertSame([41, 42], $this->mediaRepository->deleted);
        self::assertSame(['logos/kept.png'], $this->imagePaths());
    }

    public function testTheImagesOfADirectoryGoneFromDiskAreForgotten(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storeImage(40, 3, 'logos', 'logo.png');
        $this->storage->directories['icons'] = true;

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(1, $summary->imagesRemoved);
        // the folder itself stays: removing a folder is a user's decision
        self::assertSame(['icons', 'logos'], $this->folderNames());
    }

    public function testFileNamesAreComparedWithRegardToCase(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storeImage(40, 3, 'logos', 'Logo.png');
        $this->storage->addFile('logos', 'logo.png', 'bytes');

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(1, $summary->imagesAdded);
        self::assertSame(1, $summary->imagesRemoved);
        self::assertSame(['logos/logo.png'], $this->imagePaths());
    }

    public function testAnUnreadableMediaRootRemovesNothing(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storeImage(40, 3, 'logos', 'logo.png');
        $this->storage->rootAvailable = false;

        $this->expectException(MediaRootUnavailableException::class);

        try {
            ($this->handler)(new SynchronizeMediaCommand());
        } finally {
            self::assertSame([], $this->mediaRepository->deleted);
            self::assertSame(0, $this->mediaRepository->danglingLinksCleanups);
        }
    }

    public function testAMediaRootWithoutAnyFolderRemovesNothing(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storeImage(40, 3, 'logos', 'logo.png');

        $this->expectException(MediaRootUnavailableException::class);

        try {
            ($this->handler)(new SynchronizeMediaCommand());
        } finally {
            self::assertSame([], $this->mediaRepository->deleted);
        }
    }

    public function testImagesBehindSymbolicLinksAreKept(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storeFolder(4, 'linked');
        $this->storeImage(40, 3, 'logos', 'link.png');
        $this->storeImage(41, 4, 'linked', 'logo.png');
        $this->storage->addFile('logos', 'link.png', 'bytes');
        $this->storage->links['logos/link.png'] = true;
        $this->storage->addFile('linked', 'logo.png', 'bytes');
        $this->storage->linkedDirectories['linked'] = true;

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(0, $summary->imagesRemoved);
        self::assertSame([], $this->mediaRepository->deleted);
    }

    public function testAnImageWhoseStoredNameHoldsAPathIsKept(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storeImage(40, 3, 'logos', 'sub/logo.png');
        $this->storage->directories['logos'] = true;

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(0, $summary->imagesRemoved);
    }

    public function testAnUnreadableFileIsSkippedAndCounted(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storage->addFile('logos', 'locked.png', 'bytes');
        $this->storage->unreadable['logos/locked.png'] = true;
        $this->storage->addFile('logos', 'fine.png', 'bytes');

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame([0, 1, 0, 1], [$summary->foldersAdded, $summary->imagesAdded, $summary->imagesRemoved, $summary->filesSkipped]);
        self::assertSame(['logos/locked.png: unreadable'], self::skipped($summary));
        self::assertSame(['logos/fine.png'], $this->imagePaths());
    }

    public function testAFileOverTheSizeLimitIsSkippedWithoutBeingRead(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storage->addFile('logos', 'huge.png', str_repeat('x', Media::MAX_FILE_SIZE + 1));
        // reading it would fail the test: the size is checked first
        $this->storage->unreadable['logos/huge.png'] = true;
        $this->storage->failures['read'] = new \LogicException('An oversized file must not be read.');

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(['logos/huge.png: too_large'], self::skipped($summary));
        self::assertSame([], $this->imagePaths());
    }

    public function testAFileThatCannotBeRewrittenIsSkipped(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storage->addFile('logos', 'chart.svg', '<svg onload="x"/>');
        $this->validator->sanitized = ['<svg onload="x"/>' => '<svg/>'];
        $this->storage->failures['write'] = new MediaStorageFailedException('read-only');

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(['logos/chart.svg: unwritable'], self::skipped($summary));
        self::assertSame('read-only', $summary->skippedFiles->toArray()[0]->detail, 'The failure behind the skip is kept.');
        self::assertSame([], $this->imagePaths());
    }

    public function testAnSvgOfASystemFolderIsRegisteredWithoutBeingRewritten(): void
    {
        $this->storeFolder(3, 'dashboards');
        $this->storage->addFile('dashboards', 'dirty.svg', '<svg onload="x"/>');
        $this->validator->sanitized = ['<svg onload="x"/>' => '<svg/>'];

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(1, $summary->imagesAdded);
        self::assertSame(['dashboards/dirty.svg'], $this->imagePaths());
        self::assertSame('<svg onload="x"/>', $this->storage->files['dashboards/dirty.svg']);
        self::assertSame([], array_filter($this->storage->calls, static fn (string $call): bool => str_starts_with($call, 'write:')));
    }

    public function testHiddenFilesIndexPagesAndLooseFilesAreNotListed(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storage->addFile('logos', '.hidden.png', 'bytes');
        $this->storage->addFile('logos', 'index.html', '');
        $this->storage->addFile('.cache', 'thumb.png', 'bytes');
        $this->storage->rootFiles[] = 'loose.png';

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertEquals(new MediaSynchronizationSummary(0, 0, 0), $summary);
    }

    public function testAFolderIsMatchedByItsDirectoryWhenItsNameDiffers(): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('Brand'), null, new MediaDirectory('brand_dir')));
        $this->storage->addFile('brand_dir', 'logo.png', 'bytes');

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertEquals(new MediaSynchronizationSummary(0, 1, 0), $summary);
        self::assertSame(['brand_dir/logo.png'], $this->imagePaths());
    }

    public function testTheImagesOfAFolderThatCannotBeReadAreKept(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storeImage(40, 3, 'logos', 'logo.png');
        $this->storage->addFile('logos', 'logo.png', 'bytes');
        $this->storage->unreadableDirectories['logos'] = true;
        $this->storage->directories['icons'] = true;

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(0, $summary->imagesRemoved);
        self::assertSame([], $this->mediaRepository->deleted);
    }

    public function testTheImagesOfAFolderWhoseDirectoryIsADanglingLinkAreKept(): void
    {
        $this->storeFolder(3, 'mounted');
        $this->storeImage(40, 3, 'mounted', 'logo.png');
        $this->storage->danglingDirectoryLinks['mounted'] = true;
        $this->storage->directories['logos'] = true;

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(0, $summary->imagesRemoved);
        self::assertSame([], $this->mediaRepository->deleted);
    }

    public function testAnImageWhoseLinkTargetIsGoneIsForgotten(): void
    {
        $this->storeFolder(3, 'logos');
        $this->storeImage(40, 3, 'logos', 'logo.png');
        $this->storage->addFile('logos', 'logo.png', 'bytes');
        $this->storage->danglingLinks['logos/logo.png'] = true;

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(1, $summary->imagesRemoved);
    }

    public function testItLocksEveryFolderBeforeReadingAnything(): void
    {
        $journal = new OperationJournal();
        $journal->withLocksAndReads = true;

        $this->folderRepository->journal = $journal;
        $this->mediaRepository->journal = $journal;
        $this->storage->journal = $journal;
        $this->storeFolder(3, 'logos');
        $this->storage->addFile('logos', 'new.png', 'bytes');

        ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(['db:lock-all-folders', 'read:scan'], array_slice($journal->entries, 0, 2));
    }

    public function testTheDanglingFolderLinksAreCleanedUp(): void
    {
        $this->storage->directories['logos'] = true;

        ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(1, $this->mediaRepository->danglingLinksCleanups);
    }

    /**
     * @return list<string> "directory/file: reason" of each file skipped, in the order found
     */
    private static function skipped(MediaSynchronizationSummary $summary): array
    {
        return array_values(array_map(
            static fn (MediaSkippedFile $file): string => "{$file->directory}/{$file->filename}: {$file->reason->value}",
            $summary->skippedFiles->toArray(),
        ));
    }

    /**
     * @return list<string>
     */
    private function folderNames(): array
    {
        $names = array_map(static fn (MediaFolder $folder): string => $folder->name->value, $this->folderRepository->all());
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    private function imagePaths(): array
    {
        $paths = array_map(static fn (Media $media): string => "{$media->directory->value}/{$media->name->value}", $this->mediaRepository->all());
        sort($paths);

        return $paths;
    }

    private function storeFolder(int $id, string $name): void
    {
        $this->folderRepository->store(new MediaFolder(new MediaDirectoryId($id), new MediaDirectory($name)));
    }

    private function storeImage(int $id, int $folderId, string $folderName, string $filename): void
    {
        $this->mediaRepository->store(new Media(new MediaId($id), new MediaName($filename), new MediaDirectory($folderName), new MediaDirectoryId($folderId)));
    }
}
