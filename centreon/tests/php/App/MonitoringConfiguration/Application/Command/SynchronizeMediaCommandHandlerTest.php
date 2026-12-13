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
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaFolder;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaSynchronizationSummary;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFileStorage;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFileValidator;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFolderRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaRepository;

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

        self::assertEquals(new MediaSynchronizationSummary(0, 0, 0, 0), $summary);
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

        self::assertEquals(new MediaSynchronizationSummary(foldersAdded: 2, imagesAdded: 2, imagesRemoved: 0, filesSkipped: 0), $summary);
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

        self::assertEquals(new MediaSynchronizationSummary(0, 0, 0, 2), $summary);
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
        self::assertSame(['logos/ok.png'], $this->imagePaths());
    }

    public function testAFileWhoseContentIsNotAValidImageIsSkippedAndLeftOnDisk(): void
    {
        $this->storage->addFile('logos', 'fake.png', '<?php echo 1;');
        $this->validator->invalidContents = ['<?php echo 1;'];

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(0, $summary->imagesAdded);
        self::assertSame(1, $summary->filesSkipped);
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

        $summary = ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(1, $summary->imagesRemoved);
        // the folder itself stays: removing a folder is a user's decision
        self::assertSame(['logos'], $this->folderNames());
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

    public function testTheDanglingFolderLinksAreCleanedUp(): void
    {
        ($this->handler)(new SynchronizeMediaCommand());

        self::assertSame(1, $this->mediaRepository->danglingLinksCleanups);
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
