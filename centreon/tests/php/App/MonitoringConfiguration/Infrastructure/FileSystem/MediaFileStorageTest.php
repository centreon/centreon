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

namespace Tests\App\MonitoringConfiguration\Infrastructure\FileSystem;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryStateEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Exception\MediaDirectoryOnDiskException;
use App\MonitoringConfiguration\Domain\Exception\MediaRootUnavailableException;
use App\MonitoringConfiguration\Domain\Exception\MediaStorageFailedException;
use App\MonitoringConfiguration\Infrastructure\FileSystem\MediaFileStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\TemporaryMediaRoot;

final class MediaFileStorageTest extends TestCase
{
    use TemporaryMediaRoot;

    private MediaFileStorage $storage;

    protected function setUp(): void
    {
        $this->storage = new MediaFileStorage($this->createMediaRoot() . '/');
    }

    protected function tearDown(): void
    {
        $this->removeMediaRoot();
    }

    public function testWriteCreatesTheDirectoryAndTheFile(): void
    {
        $this->storage->write(new MediaDirectory('logos'), new MediaName('logo.png'), 'content');

        self::assertSame('content', file_get_contents($this->mediaPath('logos', 'logo.png')));
        self::assertSame(['logos', 'logos/logo.png'], $this->mediaRootEntries());
    }

    public function testWriteReplacesTheContentAndLeavesNoTemporaryFile(): void
    {
        $this->writeMediaFile('logos', 'logo.png', 'former');

        $this->storage->write(new MediaDirectory('logos'), new MediaName('logo.png'), 'new');

        self::assertSame('new', file_get_contents($this->mediaPath('logos', 'logo.png')));
        // no ".upload-*" left behind
        self::assertSame(['logos', 'logos/logo.png'], $this->mediaRootEntries());
    }

    public function testAWrittenFileIsReadableByTheWebServer(): void
    {
        $this->storage->write(new MediaDirectory('logos'), new MediaName('logo.png'), 'content');

        clearstatcache();
        self::assertSame(0o644, fileperms($this->mediaPath('logos', 'logo.png')) & 0o777);
    }

    public function testReadReturnsTheContent(): void
    {
        $this->writeMediaFile('logos', 'logo.png', 'content');

        self::assertSame('content', $this->storage->read(new MediaDirectory('logos'), new MediaName('logo.png')));
    }

    public function testReadingAMissingFileFailsWithoutTheServerPath(): void
    {
        try {
            $this->storage->read(new MediaDirectory('logos'), new MediaName('missing.png'));
            self::fail('A missing file cannot be read.');
        } catch (MediaStorageFailedException $exception) {
            self::assertSame('The file of the image "logos/missing.png" cannot be read.', $exception->getMessage());
        }
    }

    public function testExistsTellsWhetherTheFileIsThere(): void
    {
        $this->writeMediaFile('logos', 'logo.png', 'content');

        self::assertTrue($this->storage->exists(new MediaDirectory('logos'), new MediaName('logo.png')));
        self::assertFalse($this->storage->exists(new MediaDirectory('logos'), new MediaName('other.png')));
        self::assertFalse($this->storage->exists(new MediaDirectory('other'), new MediaName('logo.png')));
    }

    public function testFileInfoGivesTheSizeAndTheModificationTime(): void
    {
        $path = $this->writeMediaFile('logos', 'logo.png', '12345');
        touch($path, 1_700_000_000);

        $info = $this->storage->findFileInfo(new MediaDirectory('logos'), new MediaName('logo.png'));

        self::assertNotNull($info);
        self::assertSame(5, $info->size);
        self::assertSame(1_700_000_000, $info->modifiedAt->getTimestamp());
    }

    public function testFileInfoOfAMissingFileIsNull(): void
    {
        self::assertNull($this->storage->findFileInfo(new MediaDirectory('logos'), new MediaName('missing.png')));
    }

    public function testMoveRenamesWithinAFolder(): void
    {
        $this->writeMediaFile('logos', 'logo.png', 'content');

        $this->storage->move(new MediaDirectory('logos'), new MediaName('logo.png'), new MediaDirectory('logos'), new MediaName('brand.png'));

        self::assertSame(['logos', 'logos/brand.png'], $this->mediaRootEntries());
    }

    public function testMoveCreatesTheTargetDirectoryWhenMissing(): void
    {
        $this->writeMediaFile('logos', 'logo.png', 'content');

        $this->storage->move(new MediaDirectory('logos'), new MediaName('logo.png'), new MediaDirectory('icons'), new MediaName('logo.png'));

        self::assertSame(['icons', 'icons/logo.png', 'logos'], $this->mediaRootEntries());
        self::assertSame('content', file_get_contents($this->mediaPath('icons', 'logo.png')));
    }

    public function testMoveRefusesAnExistingTargetAndLeavesBothFiles(): void
    {
        $this->writeMediaFile('logos', 'logo.png', 'source');
        $this->writeMediaFile('icons', 'logo.png', 'target');

        try {
            $this->storage->move(new MediaDirectory('logos'), new MediaName('logo.png'), new MediaDirectory('icons'), new MediaName('logo.png'));
            self::fail('An existing target must not be overwritten.');
        } catch (MediaStorageFailedException $exception) {
            self::assertStringNotContainsString((string) $this->mediaRoot, $exception->getMessage());
        }

        self::assertSame('source', file_get_contents($this->mediaPath('logos', 'logo.png')));
        self::assertSame('target', file_get_contents($this->mediaPath('icons', 'logo.png')));
    }

    public function testMovingAMissingFileFails(): void
    {
        try {
            $this->storage->move(new MediaDirectory('logos'), new MediaName('missing.png'), new MediaDirectory('icons'), new MediaName('missing.png'));
            self::fail('A move of a missing file must not pass for done.');
        } catch (MediaStorageFailedException $exception) {
            self::assertStringNotContainsString((string) $this->mediaRoot, $exception->getMessage());
        }

        self::assertSame([], $this->mediaRootEntries());
    }

    public function testMovingAFileOntoItselfIsANoOp(): void
    {
        $this->writeMediaFile('logos', 'logo.png', 'content');

        $this->storage->move(new MediaDirectory('logos'), new MediaName('logo.png'), new MediaDirectory('logos'), new MediaName('logo.png'));

        self::assertSame('content', file_get_contents($this->mediaPath('logos', 'logo.png')));
    }

    public function testDeleteRemovesTheFile(): void
    {
        $this->writeMediaFile('logos', 'logo.png', 'content');

        $this->storage->delete(new MediaDirectory('logos'), new MediaName('logo.png'));

        self::assertSame(['logos'], $this->mediaRootEntries());
    }

    public function testDeletingAMissingFileIsANoOp(): void
    {
        $this->storage->delete(new MediaDirectory('logos'), new MediaName('missing.png'));

        self::assertSame([], $this->mediaRootEntries());
    }

    public function testCreateDirectoryCreatesItWithAnEmptyIndexPage(): void
    {
        $this->storage->createDirectory(new MediaDirectory('logos'));

        self::assertSame(['logos', 'logos/index.html'], $this->mediaRootEntries());
        self::assertSame('', file_get_contents($this->mediaPath('logos', 'index.html')));
    }

    public function testCreatingAnExistingDirectoryIsAConflict(): void
    {
        mkdir($this->mediaPath('logos'));

        $this->expectException(MediaDirectoryOnDiskException::class);

        $this->storage->createDirectory(new MediaDirectory('logos'));
    }

    public function testRenameDirectoryKeepsItsFiles(): void
    {
        $this->writeMediaFile('logos', 'logo.png', 'content');

        $this->storage->renameDirectory(new MediaDirectory('logos'), new MediaDirectory('brands'));

        self::assertSame(['brands', 'brands/logo.png'], $this->mediaRootEntries());
    }

    public function testRenamingADirectoryOntoAnExistingOneIsAConflict(): void
    {
        $this->writeMediaFile('logos', 'logo.png', 'content');
        mkdir($this->mediaPath('brands'));

        try {
            $this->storage->renameDirectory(new MediaDirectory('logos'), new MediaDirectory('brands'));
            self::fail('An existing directory must not be replaced.');
        } catch (MediaDirectoryOnDiskException) {
        }

        self::assertSame(['brands', 'logos', 'logos/logo.png'], $this->mediaRootEntries());
    }

    public function testRenamingAMissingDirectoryFailsWithoutCreatingAnything(): void
    {
        try {
            $this->storage->renameDirectory(new MediaDirectory('logos'), new MediaDirectory('brands'));
            self::fail('A rename of a missing directory must not pass for done.');
        } catch (MediaStorageFailedException) {
            self::assertSame([], $this->mediaRootEntries());
        }
    }

    public function testADirectoryThatIsASymbolicLinkIsALinkOrABrokenLink(): void
    {
        mkdir($this->mediaPath('elsewhere'));
        $this->writeMediaFile('', 'a_file', 'x');
        symlink($this->mediaPath('elsewhere'), $this->mediaPath('linked'));
        symlink($this->mediaPath('unmounted'), $this->mediaPath('dangling'));
        symlink($this->mediaPath('a_file'), $this->mediaPath('to_a_file'));

        self::assertSame(MediaDirectoryStateEnum::Link, $this->storage->inspectDirectory(new MediaDirectory('linked')));
        self::assertSame(MediaDirectoryStateEnum::BrokenLink, $this->storage->inspectDirectory(new MediaDirectory('dangling')));
        self::assertSame(MediaDirectoryStateEnum::BrokenLink, $this->storage->inspectDirectory(new MediaDirectory('to_a_file')));
    }

    public function testAFileIsWrittenAndMovedThroughADirectoryLink(): void
    {
        mkdir($this->mediaPath('elsewhere'));
        symlink($this->mediaPath('elsewhere'), $this->mediaPath('linked'));
        $this->writeMediaFile('logos', 'moved.png', 'moved');

        $this->storage->write(new MediaDirectory('linked'), new MediaName('logo.png'), 'content');
        $this->storage->move(new MediaDirectory('logos'), new MediaName('moved.png'), new MediaDirectory('linked'), new MediaName('moved.png'));

        self::assertSame('content', file_get_contents($this->mediaPath('elsewhere', 'logo.png')));
        self::assertSame('moved', file_get_contents($this->mediaPath('elsewhere', 'moved.png')));
        self::assertTrue(is_link($this->mediaPath('linked')), 'The link is left in place.');
    }

    public function testNothingIsWrittenThroughABrokenLink(): void
    {
        symlink($this->mediaPath('unmounted'), $this->mediaPath('dangling'));

        try {
            $this->storage->write(new MediaDirectory('dangling'), new MediaName('logo.png'), 'content');
            self::fail('A write through a broken link must not pass for done.');
        } catch (MediaStorageFailedException) {
            self::assertFileDoesNotExist($this->mediaPath('unmounted'));
        }
    }

    public function testNothingIsMovedThroughABrokenLink(): void
    {
        symlink($this->mediaPath('unmounted'), $this->mediaPath('dangling'));
        $this->writeMediaFile('logos', 'moved.png', 'moved');

        try {
            $this->storage->move(new MediaDirectory('logos'), new MediaName('moved.png'), new MediaDirectory('dangling'), new MediaName('moved.png'));
            self::fail('A move through a broken link must not pass for done.');
        } catch (MediaStorageFailedException) {
            self::assertFileExists($this->mediaPath('logos', 'moved.png'));
            self::assertFileDoesNotExist($this->mediaPath('unmounted'));
        }
    }

    public function testDeleteDirectoryRemovesItWithItsFiles(): void
    {
        $this->writeMediaFile('logos', 'logo.png', 'content');
        $this->writeMediaFile('logos', 'index.html', '');
        $this->writeMediaFile('icons', 'icon.png', 'content');

        $this->storage->deleteDirectory(new MediaDirectory('logos'));

        self::assertSame(['icons', 'icons/icon.png'], $this->mediaRootEntries());
    }

    public function testDeletingAMissingDirectoryIsANoOp(): void
    {
        $this->storage->deleteDirectory(new MediaDirectory('logos'));

        self::assertSame([], $this->mediaRootEntries());
    }

    public function testScanListsTheImageCandidatesByDirectory(): void
    {
        $this->writeMediaFile('logos', 'b.png', 'content');
        $this->writeMediaFile('logos', 'a.svg', 'content');
        $this->writeMediaFile('logos', 'index.html', '');
        $this->writeMediaFile('logos', '.hidden.png', 'content');
        $this->writeMediaFile('icons', 'icon.gif', 'content');
        $this->writeMediaFile('empty', 'index.html', '');
        $this->writeMediaFile('.trash', 'old.png', 'content');
        // a file at the root belongs to no folder
        $this->writeMediaFile('', 'stray.png', 'content');
        mkdir($this->mediaPath('logos', 'nested'));
        symlink($this->mediaPath('icons', 'icon.gif'), $this->mediaPath('logos', 'link.gif'));
        symlink($this->mediaPath('icons'), $this->mediaPath('linked'));

        self::assertSame(
            ['empty' => [], 'icons' => ['icon.gif'], 'logos' => ['a.svg', 'b.png']],
            $this->storage->scan(),
        );
    }

    public function testScanOfAMissingRootIsRefused(): void
    {
        $this->expectException(MediaRootUnavailableException::class);

        (new MediaFileStorage(sys_get_temp_dir() . '/centreon-missing-' . bin2hex(random_bytes(4))))->scan();
    }

    public function testScanOfARootThatIsAFileIsRefused(): void
    {
        $file = $this->writeMediaFile('logos', 'not-a-root', 'x');

        $this->expectException(MediaRootUnavailableException::class);

        (new MediaFileStorage($file))->scan();
    }

    public function testScanOfAnEmptyRootListsNothing(): void
    {
        self::assertSame([], $this->storage->scan());
    }

    public function testInspectDirectoryTellsAMissingAReadableAndAnUnreadableDirectory(): void
    {
        mkdir($this->mediaPath('logos'));
        // a file where the directory should be: there, but nothing can be listed in it
        $this->writeMediaFile('', 'not_a_dir', 'x');

        self::assertSame(MediaDirectoryStateEnum::Missing, $this->storage->inspectDirectory(new MediaDirectory('missing')));
        self::assertSame(MediaDirectoryStateEnum::Readable, $this->storage->inspectDirectory(new MediaDirectory('logos')));
        self::assertSame(MediaDirectoryStateEnum::Unreadable, $this->storage->inspectDirectory(new MediaDirectory('not_a_dir')));
    }

    public function testADirectoryThatCannotBeTraversedIsUnreadableAndLeftOutOfTheScan(): void
    {
        $this->skipAsRoot();
        $this->writeMediaFile('locked', 'logo.png', 'png');
        $this->writeMediaFile('logos', 'logo.png', 'png');
        chmod($this->mediaPath('locked'), 0o600);

        try {
            self::assertSame(MediaDirectoryStateEnum::Unreadable, $this->storage->inspectDirectory(new MediaDirectory('locked')));
            self::assertSame(['logos' => ['logo.png']], $this->storage->scan());
        } finally {
            chmod($this->mediaPath('locked'), 0o775);
        }
    }

    public function testARootThatCannotBeListedIsRefused(): void
    {
        $this->skipAsRoot();
        $root = (string) $this->mediaRoot;
        chmod($root, 0o300);

        try {
            $this->expectException(MediaRootUnavailableException::class);
            $this->storage->scan();
        } finally {
            chmod($root, 0o775);
        }
    }

    public function testARootThatCannotBeTraversedIsRefused(): void
    {
        $this->skipAsRoot();
        $root = (string) $this->mediaRoot;
        chmod($root, 0o600);

        try {
            $this->expectException(MediaRootUnavailableException::class);
            $this->storage->scan();
        } finally {
            chmod($root, 0o775);
        }
    }

    public function testFileInfoOfANameHoldingAPathIsNull(): void
    {
        $this->writeMediaFile('logos', 'x.png', 'png');

        self::assertNull($this->storage->findFileInfo(new MediaDirectory('logos'), new MediaName('../logos/x.png')));
    }

    public function testWritingOverASymbolicLinkReplacesTheLinkNotItsTarget(): void
    {
        $target = $this->writeMediaFile('elsewhere', 'target.png', 'original');
        mkdir($this->mediaPath('logos'));
        symlink($target, $this->mediaPath('logos', 'logo.png'));

        $this->storage->write(new MediaDirectory('logos'), new MediaName('logo.png'), 'new');

        self::assertSame('original', file_get_contents($target));
        self::assertFalse(is_link($this->mediaPath('logos', 'logo.png')));
        self::assertSame('new', file_get_contents($this->mediaPath('logos', 'logo.png')));
    }

    public function testDeletingASymbolicLinkRemovesOnlyTheLink(): void
    {
        $target = $this->writeMediaFile('elsewhere', 'target.png', 'original');
        mkdir($this->mediaPath('logos'));
        symlink($target, $this->mediaPath('logos', 'logo.png'));

        $this->storage->delete(new MediaDirectory('logos'), new MediaName('logo.png'));

        self::assertFileExists($target);
        self::assertFalse(is_link($this->mediaPath('logos', 'logo.png')));
    }

    public function testDeletingALinkedDirectoryRemovesOnlyTheLink(): void
    {
        $target = $this->writeMediaFile('elsewhere', 'target.png', 'original');
        symlink($this->mediaPath('elsewhere'), $this->mediaPath('linked'));

        $this->storage->deleteDirectory(new MediaDirectory('linked'));

        self::assertFileExists($target);
        self::assertFalse(is_link($this->mediaPath('linked')));
    }

    public function testExistsFollowsSymbolicLinks(): void
    {
        $target = $this->writeMediaFile('elsewhere', 'target.png', 'png');
        mkdir($this->mediaPath('logos'));
        symlink($target, $this->mediaPath('logos', 'link.png'));
        symlink($this->mediaPath('elsewhere'), $this->mediaPath('linked'));

        self::assertTrue($this->storage->exists(new MediaDirectory('logos'), new MediaName('link.png')));
        self::assertTrue($this->storage->exists(new MediaDirectory('linked'), new MediaName('target.png')));
        self::assertSame(['elsewhere' => ['target.png'], 'logos' => []], $this->storage->scan(), 'Links are never listed.');
    }

    public function testAFailedWriteRaisesWithoutTheServerPathAndLeavesNoTemporaryFile(): void
    {
        // a directory in the way makes the final rename fail, whoever runs the test
        mkdir($this->mediaPath('logos', 'logo.png'), 0o775, true);

        try {
            $this->storage->write(new MediaDirectory('logos'), new MediaName('logo.png'), 'content');
            self::fail('The write must fail.');
        } catch (MediaStorageFailedException $exception) {
            self::assertStringStartsWith('The file of the image "logos/logo.png" cannot be written. ', $exception->getMessage());
            self::assertStringContainsString('"logos/logo.png"', $exception->getMessage(), 'The cause names the file relative to the media root.');
            self::assertStringNotContainsString((string) $this->mediaRoot, $exception->getMessage());
        }

        self::assertSame(['logos', 'logos/logo.png'], $this->mediaRootEntries());
    }

    public function testFreeSpaceIsTheFreeSpaceOfTheDisk(): void
    {
        $free = $this->storage->findFreeSpace();

        self::assertIsInt($free);
        self::assertGreaterThan(0, $free);
    }

    public function testFreeSpaceIsUnknownWithoutARoot(): void
    {
        self::assertNull((new MediaFileStorage(sys_get_temp_dir() . '/centreon-missing-' . bin2hex(random_bytes(4))))->findFreeSpace());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideNamesThatAreNotPlainFileNames(): iterable
    {
        yield 'parent directory' => ['../x.png'];

        yield 'sub-directory' => ['a/b.png'];

        yield 'current directory' => ['.'];

        yield 'parent itself' => ['..'];
    }

    #[DataProvider('provideNamesThatAreNotPlainFileNames')]
    public function testAStoredNameThatIsNotAPlainFileNameIsRefused(string $name): void
    {
        $this->writeMediaFile('logos', 'x.png', 'content');

        try {
            $this->storage->write(new MediaDirectory('logos'), new MediaName($name), 'content');
            self::fail('The name must be refused.');
        } catch (MediaStorageFailedException $exception) {
            self::assertStringNotContainsString((string) $this->mediaRoot, $exception->getMessage());
        }

        // a legacy row holding such a name must still be deletable: its file step is skipped
        $this->storage->delete(new MediaDirectory('logos'), new MediaName($name));
        self::assertFileExists($this->mediaPath('logos', 'x.png'));
    }

    public function testAStoredDirectoryNoFolderMayHaveNowIsRefused(): void
    {
        $this->writeMediaFile('cisco.v2', 'router.png', 'content');
        $directory = MediaDirectory::stored('cisco.v2');

        foreach ([
            fn () => $this->storage->write($directory, new MediaName('new.png'), 'content'),
            fn () => $this->storage->delete($directory, new MediaName('router.png')),
            fn (): MediaDirectoryStateEnum => $this->storage->inspectDirectory($directory),
        ] as $operation) {
            try {
                $operation();
                self::fail('A directory no folder may have now must not reach the disk.');
            } catch (MediaStorageFailedException $exception) {
                self::assertStringNotContainsString((string) $this->mediaRoot, $exception->getMessage());
            }
        }

        self::assertFileExists($this->mediaPath('cisco.v2', 'router.png'));
        self::assertFileDoesNotExist($this->mediaPath('cisco.v2', 'new.png'));
        self::assertNull($this->storage->findFileInfo($directory, new MediaName('router.png')));
    }

    private function skipAsRoot(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('Root reads and traverses any directory.');
        }
    }
}
