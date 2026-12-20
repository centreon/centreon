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

final class PatchMediaFolderProcessorTest extends ApiTestCase
{
    use ImagesApiTestTrait;
    private const URI = '/api/administration/images/folders/';
    private const PATCH = ['headers' => ['Content-Type' => 'application/merge-patch+json']];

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
        $this->request('PATCH', self::URI . $this->insertFolder('logos'), self::PATCH + ['json' => ['name' => 'brand']]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItRenamesTheFolderAndItsDirectoryKeepingTheImages(): void
    {
        $folderId = $this->insertFolder('logos', 'Brand');
        $imageId = $this->insertImage($folderId, 'logo.png', 'png');
        $this->login();

        $response = $this->request('PATCH', self::URI . $folderId, self::PATCH + ['json' => ['name' => 'brand']]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $response->getContent());
        self::assertSame(
            ['dir_name' => 'brand', 'dir_alias' => 'brand', 'dir_comment' => 'Brand'],
            $this->connection->fetchAssociative('SELECT dir_name, dir_alias, dir_comment FROM view_img_dir WHERE dir_id = ?', [$folderId]),
        );
        self::assertSame($folderId, $this->imageRow($imageId)['folder_id'] ?? null);
        self::assertSame(['brand', 'brand/logo.png'], $this->mediaRootEntries());
    }

    public function testRenamingALegacyFolderRenamesItsDirectoryAndAlignsItsAlias(): void
    {
        $folderId = $this->insertFolder('Brand', directory: 'brand_dir');
        $this->insertImage($folderId, 'logo.png', 'png');
        $this->login();

        $this->request('PATCH', self::URI . $folderId, self::PATCH + ['json' => ['name' => 'brand']]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(
            ['dir_name' => 'brand', 'dir_alias' => 'brand'],
            $this->connection->fetchAssociative('SELECT dir_name, dir_alias FROM view_img_dir WHERE dir_id = ?', [$folderId]),
        );
        self::assertSame(['brand', 'brand/logo.png'], $this->mediaRootEntries());
    }

    public function testRenamingAFolderSharingItsDirectoryIsAConflict(): void
    {
        $folderId = $this->insertFolder('logos');
        $this->insertImage($folderId, 'logo.png', 'png');
        $this->connection->insert('view_img_dir', ['dir_name' => 'Logos_old', 'dir_alias' => 'logos']);
        $this->login();

        $this->request('PATCH', self::URI . $folderId, self::PATCH + ['json' => ['name' => 'brand']]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('logos', $this->fetchString('SELECT dir_name FROM view_img_dir WHERE dir_id = ?', [$folderId]));
        self::assertSame(['logos', 'logos/logo.png'], $this->mediaRootEntries());
    }

    public function testRenamingOntoADirectoryOnlyOnDiskIsAFieldErrorChangingNothing(): void
    {
        $folderId = $this->insertFolder('logos');
        $this->insertImage($folderId, 'logo.png', 'png');
        $this->writeMediaFile('stray', 'loose.png', 'png');
        $this->login();

        $response = $this->request('PATCH', self::URI . $folderId, self::PATCH + ['json' => ['name' => 'stray']]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('[name] A directory named "stray" already exists on disk: synchronize the images first.', $this->errorMessage($response));
        self::assertSame('logos', $this->fetchString('SELECT dir_alias FROM view_img_dir WHERE dir_id = ?', [$folderId]));
        self::assertSame(['logos', 'logos/logo.png', 'stray', 'stray/loose.png'], $this->mediaRootEntries());
    }

    public function testRenamingAFolderWhoseDirectoryIsMissingIsAConflict(): void
    {
        $folderId = $this->insertFolder('logos', withDirectory: false);
        $this->login();

        $response = $this->request('PATCH', self::URI . $folderId, self::PATCH + ['json' => ['name' => 'brand']]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(40906, $this->errorCode($response));
        self::assertSame('logos', $this->fetchString('SELECT dir_name FROM view_img_dir WHERE dir_id = ?', [$folderId]));
        self::assertSame([], $this->mediaRootEntries());
    }

    public function testRenamingAFolderWhoseDirectoryIsALinkIsAConflictSayingSo(): void
    {
        $folderId = $this->insertFolder('logos', withDirectory: false);
        $this->writeMediaFile('elsewhere', 'logo.png', 'png');
        symlink($this->mediaPath('elsewhere'), $this->mediaPath('logos'));
        $this->login();

        $response = $this->request('PATCH', self::URI . $folderId, self::PATCH + ['json' => ['name' => 'brand']]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(40906, $this->errorCode($response));
        self::assertSame('The directory of this folder is a link to another place: it cannot be renamed from here.', $this->errorMessage($response));
        self::assertSame('logos', $this->fetchString('SELECT dir_name FROM view_img_dir WHERE dir_id = ?', [$folderId]));
        self::assertTrue(is_link($this->mediaPath('logos')));
    }

    public function testItClearsTheComment(): void
    {
        $folderId = $this->insertFolder('logos', 'Brand');
        $this->login();

        $this->request('PATCH', self::URI . $folderId, self::PATCH + ['json' => ['comment' => null]]);

        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->connection->fetchOne('SELECT dir_comment FROM view_img_dir WHERE dir_id = ?', [$folderId]));
        self::assertSame(['logos'], $this->mediaRootEntries());
    }

    public function testANameTakenIsAConflict(): void
    {
        $folderId = $this->insertFolder('logos');
        $this->insertFolder('icons');
        $this->login();

        $response = $this->request('PATCH', self::URI . $folderId, self::PATCH + ['json' => ['name' => 'Icons']]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(40902, $this->errorCode($response));
        self::assertSame(['icons', 'logos'], $this->mediaRootEntries());
    }

    public function testASystemFolderIsNotFound(): void
    {
        $folderId = $this->insertFolder('ppm');
        $this->login();

        $this->request('PATCH', self::URI . $folderId, self::PATCH + ['json' => ['name' => 'packs']]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['ppm'], $this->mediaRootEntries());
    }

    public function testAReservedNameIsRefused(): void
    {
        $folderId = $this->insertFolder('logos');
        $this->login();

        $response = $this->request('PATCH', self::URI . $folderId, self::PATCH + ['json' => ['name' => 'ppm']]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('[name] This folder name is reserved.', $this->errorMessage($response));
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

        $this->request('PATCH', self::URI . $folderId, self::PATCH + ['json' => ['name' => 'brand']]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['logos'], $this->mediaRootEntries());
    }
}
