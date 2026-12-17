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

use ApiPlatform\Metadata\Post;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaSkippedFile;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaSkipReasonEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaSynchronizationSummary;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\MediaSynchronizationOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\SynchronizeMediaProcessor;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\ApiPlatform\SameOriginRequestListener;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\ImagesApiTestTrait;
use Tests\App\MonitoringConfiguration\Infrastructure\ImageFixtures;
use Tests\App\Shared\ApiTestCase;
use Tests\App\Shared\Double\CommandBusSpy;
use Tests\App\Shared\Infrastructure\Messenger\Double\LoggerSpy;

/**
 * The HTTP wiring of synchronizing the database with the media root: who may run it, and what it changes on a
 * real database and disk. The registration rules are pinned by the handler's unit test.
 */
final class SynchronizeMediaProcessorTest extends ApiTestCase
{
    use ImagesApiTestTrait;

    /** The header a same-origin page sends, required by the writes a cross-site form could send. */
    private const SAME_ORIGIN = ['headers' => [SameOriginRequestListener::HEADER => SameOriginRequestListener::HEADER_VALUE]];
    private const URI = '/api/administration/images/synchronization';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpImages();
    }

    protected function tearDown(): void
    {
        $this->tearDownImages();
        parent::tearDown();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('POST', self::URI, self::SAME_ORIGIN);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItRegistersWhatIsOnDiskAndForgetsWhatIsGone(): void
    {
        $logosId = $this->insertFolder('logos');
        $keptId = $this->insertImage($logosId, 'kept.png', ImageFixtures::png());
        $goneId = $this->insertImage($logosId, 'gone.png', null);
        // a link legacy deletions left behind
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $logosId, 'img_img_id' => 2_100_000_000]);
        $this->writeMediaFile('logos', 'new.png', ImageFixtures::png());
        $this->writeMediaFile('logos', 'index.html', '');
        $this->writeMediaFile('logos', '.hidden.png', ImageFixtures::png());
        $this->writeMediaFile('logos', 'shell.png', ImageFixtures::php());
        $this->writeMediaFile('logos', 'notes.txt', 'text');
        $this->writeMediaFile('fresh', 'chart.svg', ImageFixtures::svgWithScript());
        $this->writeMediaFile('dashboards', 'thumbnail.png', ImageFixtures::png());
        $this->writeMediaFile('bad name', 'logo.png', ImageFixtures::png());
        $this->login();

        $response = $this->request('POST', self::URI, self::SAME_ORIGIN);

        self::assertResponseIsSuccessful();
        $body = $response->toArray();
        self::assertSame(
            [
                'folders_added' => 2,
                'images_added' => 3,
                'images_removed' => 1,
                'files_skipped' => 3,
                'skipped_by_reason' => ['unsupported_folder_name' => 1, 'unsupported_file_name' => 1, 'too_large' => 0, 'unreadable' => 0, 'invalid_content' => 1, 'unwritable' => 0],
            ],
            array_intersect_key($body, array_flip(['folders_added', 'images_added', 'images_removed', 'files_skipped', 'skipped_by_reason'])),
        );
        self::assertSame(
            [
                ['folder' => 'bad name', 'file' => 'logo.png', 'reason' => 'unsupported_folder_name'],
                ['folder' => 'logos', 'file' => 'notes.txt', 'reason' => 'unsupported_file_name'],
                ['folder' => 'logos', 'file' => 'shell.png', 'reason' => 'invalid_content'],
            ],
            self::skipped($body),
        );
        self::assertSame(
            ['dashboards/thumbnail.png', 'fresh/chart.svg', 'logos/kept.png', 'logos/new.png'],
            $this->registeredImages(['logos', 'fresh', 'dashboards', 'bad name']),
            'Each file found on disk is registered once, or skipped; the image whose file is gone is forgotten.',
        );
        self::assertNotNull($this->imageRow($keptId));
        self::assertNull($this->imageRow($goneId));
        self::assertSame(1, $this->countImagesNamed('new.png'));
        self::assertSame(1, $this->countImagesNamed('chart.svg'));
        self::assertSame(1, $this->countImagesNamed('thumbnail.png'), 'System folders are synchronized too.');
        self::assertSame(0, $this->countImagesNamed('shell.png'));
        self::assertSame(0, $this->countImagesNamed('.hidden.png'));
        self::assertStringNotContainsString('script', (string) file_get_contents($this->mediaPath('fresh', 'chart.svg')));
        self::assertFileExists($this->mediaPath('logos', 'shell.png'), 'A skipped file is left on disk.');
        self::assertSame('0', $this->fetchString('SELECT COUNT(*) FROM view_img_dir_relation WHERE img_img_id = 2100000000'));
    }

    public function testItIsRefusedWithoutTheSameOriginHeader(): void
    {
        $this->insertImage($this->insertFolder('logos'), 'gone.png', null);
        $this->writeMediaFile('logos', 'new.png', ImageFixtures::png());
        $this->login();

        $response = $this->request('POST', self::URI);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('This request must be sent with the "X-Requested-With: XMLHttpRequest" header.', $this->errorMessage($response));
        self::assertSame(1, $this->countImagesNamed('gone.png'));
        self::assertSame(0, $this->countImagesNamed('new.png'));
    }

    public function testAMissingMediaRootRemovesNothing(): void
    {
        $this->insertImage($this->insertFolder('logos'), 'logo.png', ImageFixtures::png());
        $this->removeMediaRoot();
        $this->login();

        $response = $this->request('POST', self::URI, self::SAME_ORIGIN);

        self::assertResponseStatusCodeSame(503);
        self::assertSame('The images directory is missing or cannot be read: nothing was synchronized.', $this->errorMessage($response));
        self::assertSame(1, $this->countImagesNamed('logo.png'));
    }

    public function testAMediaRootWithoutAnyFolderRemovesNothing(): void
    {
        $this->insertImage($this->insertFolder('logos', withDirectory: false), 'logo.png', null);
        $this->login();

        $this->request('POST', self::URI, self::SAME_ORIGIN);

        self::assertResponseStatusCodeSame(503);
        self::assertSame(1, $this->countImagesNamed('logo.png'));
    }

    public function testImagesBehindSymbolicLinksAreKept(): void
    {
        $outside = $this->writeMediaFile('elsewhere', 'target.png', ImageFixtures::png());
        mkdir($this->mediaPath('elsewhere', 'linked'));
        $this->writeMediaFile('elsewhere/linked', 'logo.png', ImageFixtures::png());
        $logosId = $this->insertFolder('logos');
        $linkedId = $this->insertFolder('linked', withDirectory: false);
        symlink($this->mediaPath('elsewhere', 'linked'), $this->mediaPath('linked'));
        symlink($outside, $this->mediaPath('logos', 'link.png'));
        $this->insertImage($logosId, 'link.png', null);
        $this->insertImage($linkedId, 'logo.png', null);
        $this->login();

        $body = $this->request('POST', self::URI, self::SAME_ORIGIN)->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(0, $body['images_removed']);
        self::assertSame(1, $this->countImagesNamed('link.png'));
        self::assertSame(1, $this->countImagesNamed('logo.png'));
    }

    public function testAFileOverTheSizeLimitIsSkipped(): void
    {
        $this->insertFolder('logos');
        $this->writeMediaFile('logos', 'huge.png', ImageFixtures::png() . str_repeat("\0", 2_000_001));
        $this->login();

        $body = $this->request('POST', self::URI, self::SAME_ORIGIN)->toArray();

        self::assertSame(1, $body['files_skipped']);
        self::assertSame([['folder' => 'logos', 'file' => 'huge.png', 'reason' => 'too_large']], self::skipped($body));
        self::assertSame(0, $this->countImagesNamed('huge.png'));
    }

    public function testAnUnreadableFileIsSkipped(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('Root reads any file.');
        }

        $this->insertFolder('logos');
        $path = $this->writeMediaFile('logos', 'locked.png', ImageFixtures::png());
        chmod($path, 0o000);
        $this->login();

        try {
            $body = $this->request('POST', self::URI, self::SAME_ORIGIN)->toArray();
        } finally {
            chmod($path, 0o644);
        }

        self::assertSame(1, $body['files_skipped']);
        self::assertSame([['folder' => 'logos', 'file' => 'locked.png', 'reason' => 'unreadable']], self::skipped($body));
        self::assertSame(0, $this->countImagesNamed('locked.png'));
    }

    public function testTheSkippedFilesListedAreCappedButAllCounted(): void
    {
        $this->insertFolder('logos');
        for ($index = 0; $index <= MediaSynchronizationOutput::MAX_SKIPPED_LISTED; $index++) {
            $this->writeMediaFile('logos', sprintf('notes-%03d.txt', $index), 'text');
        }
        $this->login();

        $body = $this->request('POST', self::URI, self::SAME_ORIGIN)->toArray();

        self::assertSame(MediaSynchronizationOutput::MAX_SKIPPED_LISTED + 1, $body['files_skipped']);
        self::assertIsArray($body['skipped_by_reason']);
        self::assertSame(MediaSynchronizationOutput::MAX_SKIPPED_LISTED + 1, $body['skipped_by_reason']['unsupported_file_name']);
        $skipped = self::skipped($body);
        self::assertCount(MediaSynchronizationOutput::MAX_SKIPPED_LISTED, $skipped);
        self::assertSame(['folder' => 'logos', 'file' => 'notes-000.txt', 'reason' => 'unsupported_file_name'], $skipped[0]);
    }

    public function testTheSkippedFilesAreLoggedOnceByReasonTheirListCapped(): void
    {
        $files = [new MediaSkippedFile('logos', 'chart.svg', MediaSkipReasonEnum::Unwritable, 'The file of the image "logos/chart.svg" cannot be written.')];
        for ($index = 0; $index <= MediaSynchronizationOutput::MAX_SKIPPED_LISTED; $index++) {
            $files[] = new MediaSkippedFile('logos', "notes-{$index}.txt", MediaSkipReasonEnum::UnsupportedFileName);
        }
        $bus = new CommandBusSpy();
        $bus->result = new MediaSynchronizationSummary(0, 0, 0, new Collection($files, MediaSkippedFile::class));
        $logger = new LoggerSpy();

        (new SynchronizeMediaProcessor($bus, $logger))->process(null, new Post());

        self::assertCount(2, $logger->warningMessages);
        self::assertSame(
            ['message' => 'Image files left out of the synchronization', 'context' => ['reason' => 'unwritable', 'count' => 1, 'files' => ['logos/chart.svg: The file of the image "logos/chart.svg" cannot be written.']]],
            $logger->warningMessages[0],
        );
        $context = $logger->warningMessages[1]['context'];
        self::assertSame(['unsupported_file_name', MediaSynchronizationOutput::MAX_SKIPPED_LISTED + 1], [$context['reason'] ?? null, $context['count'] ?? null]);
        self::assertIsArray($context['files'] ?? null);
        self::assertCount(MediaSynchronizationOutput::MAX_SKIPPED_LISTED, $context['files']);
    }

    public function testAnSvgOfASystemFolderIsRegisteredWithoutBeingRewritten(): void
    {
        $shipped = ImageFixtures::svgWithScript();
        $this->writeMediaFile('ppm', 'pack.svg', $shipped);
        $this->login();

        $this->request('POST', self::URI, self::SAME_ORIGIN);

        self::assertResponseIsSuccessful();
        self::assertSame($shipped, file_get_contents($this->mediaPath('ppm', 'pack.svg')));
        self::assertSame(1, $this->countImagesNamed('pack.svg'));
    }

    public function testALegacyFolderIsSynchronizedFromItsDirectory(): void
    {
        $this->insertFolder('Brand', directory: 'brand_dir');
        $this->writeMediaFile('brand_dir', 'logo.png', ImageFixtures::png());
        $this->login();

        $body = $this->request('POST', self::URI, self::SAME_ORIGIN)->toArray();

        self::assertSame([0, 1], [$body['folders_added'], $body['images_added']]);
    }

    public function testTheImagesOfAFolderThatCannotBeTraversedAreKept(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('Root traverses any directory.');
        }

        $lockedId = $this->insertFolder('locked');
        $this->insertImage($lockedId, 'logo.png', ImageFixtures::png());
        $this->insertImage($lockedId, 'gone.png', null);
        $this->insertFolder('logos');
        chmod($this->mediaPath('locked'), 0o600);
        $this->login();

        try {
            $body = $this->request('POST', self::URI, self::SAME_ORIGIN)->toArray();
        } finally {
            chmod($this->mediaPath('locked'), 0o775);
        }

        self::assertSame(0, $body['images_removed']);
        self::assertSame(['locked/gone.png', 'locked/logo.png'], $this->registeredImages(['locked']));
    }

    public function testLegacyFoldersOfInvalidNamesNeitherBreakNorLoseAnything(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => 'cisco.v2', 'dir_alias' => 'cisco.v2']);
        $invalidId = (int) $this->connection->lastInsertId();
        $this->insertImage($invalidId, 'router.png', ImageFixtures::png());
        $this->connection->insert('view_img_dir', ['dir_name' => 'my icons', 'dir_alias' => 'my_icons']);
        $renamedId = (int) $this->connection->lastInsertId();
        $this->insertImage($renamedId, 'switch.png', ImageFixtures::png());
        $this->insertFolder('logos');
        $this->writeMediaFile('logos', 'new.png', ImageFixtures::png());
        $this->login();

        $body = $this->request('POST', self::URI, self::SAME_ORIGIN)->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame([0, 1, 0], [$body['folders_added'], $body['images_added'], $body['images_removed']]);
        self::assertSame(['cisco.v2/router.png', 'logos/new.png', 'my_icons/switch.png'], $this->registeredImages(['cisco.v2', 'my_icons', 'logos']));
    }

    public function testTheImagesOfAFolderWhoseDirectoryIsADanglingLinkAreKept(): void
    {
        $mountedId = $this->insertFolder('mounted', withDirectory: false);
        $this->insertImage($mountedId, 'logo.png', null);
        // a disk not mounted yet
        symlink($this->mediaPath('unmounted'), $this->mediaPath('mounted'));
        $this->insertFolder('logos');
        $this->login();

        $body = $this->request('POST', self::URI, self::SAME_ORIGIN)->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(0, $body['images_removed']);
        self::assertSame(['mounted/logo.png'], $this->registeredImages(['mounted']));
    }

    public function testALegacyImageWhoseNameHasALeadingSpaceIsKept(): void
    {
        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, ' logo.png', null);
        $this->login();

        $body = $this->request('POST', self::URI, self::SAME_ORIGIN)->toArray();

        self::assertSame(0, $body['images_removed']);
        self::assertSame(' logo.png', $this->imageRow($imageId)['img_path'] ?? null);
    }

    public function testASecondRunChangesNothing(): void
    {
        $this->writeMediaFile('logos', 'logo.png', ImageFixtures::png());
        $this->login();

        $this->request('POST', self::URI, self::SAME_ORIGIN);
        $body = $this->request('POST', self::URI, self::SAME_ORIGIN)->toArray();

        self::assertSame([0, 0, 0, 0], [$body['folders_added'], $body['images_added'], $body['images_removed'], $body['files_skipped']]);
    }

    public function testAUserWithAccessToAllFoldersMaySynchronize(): void
    {
        $this->insertFolder('logos');
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, true);

        $this->request('POST', self::URI, self::SAME_ORIGIN);

        self::assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{?int, bool}>
     */
    public static function provideMissingRights(): iterable
    {
        yield 'without the page' => [null, true];

        yield 'with the page read-only' => [self::ACL_ACCESS_READ_ONLY, true];

        yield 'without access to all folders' => [self::ACL_ACCESS_READ_WRITE, false];
    }

    #[DataProvider('provideMissingRights')]
    public function testItIsForbiddenWithoutTheRights(?int $accessRight, bool $allFolders): void
    {
        $this->writeMediaFile('logos', 'logo.png', ImageFixtures::png());
        $this->loginAsImagesUser($accessRight, $allFolders ? true : []);

        $response = $this->request('POST', self::URI, self::SAME_ORIGIN);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to synchronize images', $this->errorMessage($response));
        self::assertSame(0, $this->countImagesNamed('logo.png'));
    }

    /**
     * @param array<mixed> $body
     *
     * @return list<array<mixed>> the skipped files listed, without their JSON-LD type
     */
    private static function skipped(array $body): array
    {
        self::assertIsList($body['skipped']);

        return array_map(static function (mixed $file): array {
            self::assertIsArray($file);

            return array_diff_key($file, ['@type' => true]);
        }, $body['skipped']);
    }
}
