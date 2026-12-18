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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\MediaFolder;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\ImagesApiTestTrait;
use Tests\App\Shared\ApiTestCase;

final class DeleteMediaFolderProcessorTest extends ApiTestCase
{
    use ImagesApiTestTrait;
    private const URI = '/api/administration/images/folders/';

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
        $this->request('DELETE', self::URI . $this->insertFolder('logos'));

        self::assertResponseStatusCodeSame(401);
    }

    public function testItDeletesTheFolderWithItsImagesAndDirectory(): void
    {
        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, 'logo.png', 'png');
        $keptFolderId = $this->insertFolder('icons');
        $keptImageId = $this->insertImage($keptFolderId, 'arrow.png', 'png');
        $this->login();

        $response = $this->request('DELETE', self::URI . $folderId);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $response->getContent());
        self::assertFalse($this->connection->fetchOne('SELECT dir_id FROM view_img_dir WHERE dir_id = ?', [$folderId]));
        self::assertNull($this->imageRow($imageId));
        self::assertNotNull($this->imageRow($keptImageId));
        self::assertSame(['icons', 'icons/arrow.png'], $this->mediaRootEntries());
    }

    public function testASystemFolderIsNotFoundAndKept(): void
    {
        $folderId = $this->insertFolder('dashboards');
        $this->insertImage($folderId, 'thumbnail.png', 'png');
        $this->login();

        $this->request('DELETE', self::URI . $folderId);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['dashboards', 'dashboards/thumbnail.png'], $this->mediaRootEntries());
    }

    public function testAFolderSharingItsDirectoryWithAnotherIsNotDeleted(): void
    {
        $folderId = $this->insertFolder('logos');
        $this->insertImage($folderId, 'logo.png', 'png');
        $this->connection->insert('view_img_dir', ['dir_name' => 'Logos_old', 'dir_alias' => 'logos']);
        $otherId = (int) $this->connection->lastInsertId();
        $this->insertImage($otherId, 'other.png', 'png');
        $this->login();

        $response = $this->request('DELETE', self::URI . $folderId);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(40904, $this->errorCode($response));
        self::assertSame('Another folder keeps its files in the same directory on disk: rename or delete that folder first.', $this->errorMessage($response));
        self::assertSame(['logos', 'logos/logo.png', 'logos/other.png'], $this->mediaRootEntries());
        self::assertSame('2', $this->fetchString('SELECT COUNT(*) FROM view_img_dir_relation WHERE dir_dir_parent_id IN (?, ?)', [$folderId, $otherId]));
    }

    public function testAFolderWhoseDirectoryCannotBeDeletedIsKeptWithItsImages(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('Root deletes in any directory.');
        }

        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, 'logo.png', 'png');
        $root = (string) $this->mediaRoot;
        chmod($root, 0o555);
        $this->login();

        try {
            $this->request('DELETE', self::URI . $folderId);
        } finally {
            chmod($root, 0o775);
        }

        self::assertResponseStatusCodeSame(500);
        self::assertNotNull($this->imageRow($imageId));
        self::assertSame('logos', $this->fetchString('SELECT dir_name FROM view_img_dir WHERE dir_id = ?', [$folderId]));
    }

    public function testAnUnknownFolderIsNotFound(): void
    {
        $this->login();

        $this->request('DELETE', self::URI . '2100000000');

        self::assertResponseStatusCodeSame(404);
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
        $folderId = $this->insertFolder('logos');
        $this->loginAsImagesUser($accessRight, $allFolders ? true : [$folderId]);

        $this->request('DELETE', self::URI . $folderId);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['logos'], $this->mediaRootEntries());
    }
}
