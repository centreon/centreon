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

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\ImagesApiTestTrait;
use Tests\App\Shared\ApiTestCase;

/**
 * The HTTP wiring of deleting an image: access gates, folder scope, and the row and the file going together.
 */
final class DeleteMediaProcessorTest extends ApiTestCase
{
    use ImagesApiTestTrait;
    private const URI = '/api/administration/images/';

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
        $imageId = $this->insertImage($this->insertFolder('logos'), 'logo.png', 'png');

        $this->request('DELETE', self::URI . $imageId);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItDeletesTheImageAndItsFile(): void
    {
        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, 'logo.png', 'png');
        $keptId = $this->insertImage($folderId, 'kept.png', 'png');
        $this->login();

        $response = $this->request('DELETE', self::URI . $imageId);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $response->getContent());
        self::assertNull($this->imageRow($imageId));
        self::assertSame('0', $this->fetchString('SELECT COUNT(*) FROM view_img_dir_relation WHERE img_img_id = ?', [$imageId]));
        self::assertNotNull($this->imageRow($keptId));
        self::assertSame(['logos', 'logos/kept.png'], $this->mediaRootEntries());
    }

    public function testARestrictedUserDeletesOnlyTheLinkOfAnImageLegacyLinkedToAFolderNotGrantedToo(): void
    {
        $otherId = $this->insertFolder('logos');
        $grantedId = $this->insertFolder('granted');
        $imageId = $this->insertImage($otherId, 'logo.png', 'theirs');
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $grantedId, 'img_img_id' => $imageId]);
        $this->writeMediaFile('granted', 'logo.png', 'mine');
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, [$grantedId]);

        $this->request('DELETE', self::URI . $imageId);

        self::assertResponseStatusCodeSame(204);
        self::assertSame($otherId, $this->imageRow($imageId)['folder_id'] ?? null, 'The image stays in the other folder.');
        self::assertSame('1', $this->fetchString('SELECT COUNT(*) FROM view_img_dir_relation WHERE img_img_id = ?', [$imageId]));
        self::assertSame(['granted', 'logos', 'logos/logo.png'], $this->mediaRootEntries());
    }

    public function testDeletingTheLastLinkOfAnImageDeletesIt(): void
    {
        $logosId = $this->insertFolder('logos');
        $iconsId = $this->insertFolder('icons');
        $imageId = $this->insertImage($logosId, 'logo.png', 'png');
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $iconsId, 'img_img_id' => $imageId]);
        $this->writeMediaFile('icons', 'logo.png', 'png');
        $this->login();

        $this->request('DELETE', self::URI . $imageId);
        self::assertResponseStatusCodeSame(204);
        self::assertSame($iconsId, $this->imageRow($imageId)['folder_id'] ?? null);

        $this->request('DELETE', self::URI . $imageId);
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->imageRow($imageId));
        self::assertSame(['icons', 'logos'], $this->mediaRootEntries());
    }

    public function testAnImageWhoseFileIsMissingIsDeletedToo(): void
    {
        $imageId = $this->insertImage($this->insertFolder('logos'), 'gone.png', null);
        $this->login();

        $this->request('DELETE', self::URI . $imageId);

        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->imageRow($imageId));
    }

    public function testALegacyImageWhoseStoredNameHoldsAPathIsDeletedWithoutTouchingAnyFile(): void
    {
        $folderId = $this->insertFolder('logos');
        $this->writeMediaFile('logos', 'kept.png', 'png');
        $imageId = $this->insertImage($folderId, '../logos/kept.png', null);
        $this->login();

        $this->request('DELETE', self::URI . $imageId);

        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->imageRow($imageId));
        self::assertSame(['logos', 'logos/kept.png'], $this->mediaRootEntries());
    }

    public function testALegacyFolderLosesTheFileOfItsDirectory(): void
    {
        $folderId = $this->insertFolder('Brand', directory: 'brand_dir');
        $imageId = $this->insertImage($folderId, 'logo.png', 'png');
        $this->login();

        $this->request('DELETE', self::URI . $imageId);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(['brand_dir'], $this->mediaRootEntries());
    }

    public function testARestrictedUserDeletesAnImageOfAFolderTheyAreGranted(): void
    {
        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, 'logo.png', 'png');
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, [$folderId]);

        $this->request('DELETE', self::URI . $imageId);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(['logos'], $this->mediaRootEntries());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideImagesOutOfReach(): iterable
    {
        yield 'in a folder not granted' => ['other', false];

        yield 'in a system folder, even for an admin' => ['dashboards', true];
    }

    #[DataProvider('provideImagesOutOfReach')]
    public function testAnImageOutOfReachIsNotFoundAndKept(string $folder, bool $asAdmin): void
    {
        $grantedId = $this->insertFolder('granted');
        $imageId = $this->insertImage($this->insertFolder($folder), 'logo.png', 'png');
        $asAdmin ? $this->login() : $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, [$grantedId]);

        $this->request('DELETE', self::URI . $imageId);

        self::assertResponseStatusCodeSame(404);
        self::assertNotNull($this->imageRow($imageId));
        self::assertFileExists($this->mediaPath($folder, 'logo.png'));
    }

    public function testAFileThatCannotBeDeletedKeepsItsImage(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('Root deletes in any directory.');
        }

        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, 'logo.png', 'png');
        chmod($this->mediaPath('logos'), 0o555);
        $this->login();

        try {
            $this->request('DELETE', self::URI . $imageId);
        } finally {
            chmod($this->mediaPath('logos'), 0o775);
        }

        self::assertResponseStatusCodeSame(500);
        self::assertNotNull($this->imageRow($imageId));
        self::assertFileExists($this->mediaPath('logos', 'logo.png'));
    }

    public function testAnUnknownImageIsNotFound(): void
    {
        $this->login();

        $this->request('DELETE', self::URI . '2100000000');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return iterable<string, array{?int}>
     */
    public static function provideMissingPageRights(): iterable
    {
        yield 'without the page' => [null];

        yield 'with the page read-only' => [self::ACL_ACCESS_READ_ONLY];
    }

    #[DataProvider('provideMissingPageRights')]
    public function testItIsForbiddenWithoutThePageInReadAndWriteMode(?int $accessRight): void
    {
        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, 'logo.png', 'png');
        $this->loginAsImagesUser($accessRight, [$folderId]);

        $response = $this->request('DELETE', self::URI . $imageId);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to delete images', $this->errorMessage($response));
        self::assertNotNull($this->imageRow($imageId));
        self::assertFileExists($this->mediaPath('logos', 'logo.png'));
    }
}
