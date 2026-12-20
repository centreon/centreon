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
 * The HTTP wiring of renaming, moving and commenting an image: access gates, folder scope on both ends, conflicts,
 * and the file following its row.
 */
final class PatchMediaProcessorTest extends ApiTestCase
{
    use ImagesApiTestTrait;
    private const URI = '/api/administration/images/';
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
        $imageId = $this->insertImage($this->insertFolder('logos'), 'logo.png', 'png');

        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['name' => 'brand']]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItRenamesTheImageAndItsFileKeepingTheExtension(): void
    {
        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, 'logo.png', 'png');
        $this->login();

        $response = $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['name' => 'brand']]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $response->getContent());
        self::assertSame(['img_name' => 'brand', 'img_path' => 'brand.png', 'img_comment' => null, 'folder_id' => $folderId], $this->imageRow($imageId));
        self::assertSame(['logos', 'logos/brand.png'], $this->mediaRootEntries());
    }

    public function testItMovesTheImageAndItsFileToAnotherFolder(): void
    {
        $fromId = $this->insertFolder('logos');
        $toId = $this->insertFolder('icons');
        $imageId = $this->insertImage($fromId, 'logo.png', 'png');
        $this->login();

        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['folder_id' => $toId]]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame($toId, $this->imageRow($imageId)['folder_id'] ?? null);
        self::assertSame(['icons', 'icons/logo.png', 'logos'], $this->mediaRootEntries());
    }

    public function testItSetsThenClearsTheComment(): void
    {
        $imageId = $this->insertImage($this->insertFolder('logos'), 'logo.png', 'png');
        $this->login();

        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['comment' => 'Brand']]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('Brand', $this->imageRow($imageId)['img_comment'] ?? null);

        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['comment' => null]]);
        self::assertResponseStatusCodeSame(204);
        self::assertArrayHasKey('img_comment', (array) $this->imageRow($imageId));
        self::assertNull(((array) $this->imageRow($imageId))['img_comment']);
        self::assertSame(['logos', 'logos/logo.png'], $this->mediaRootEntries(), 'A comment change leaves the file alone.');
    }

    public function testARestrictedUserMovesAnImageBetweenFoldersTheyAreGranted(): void
    {
        $fromId = $this->insertFolder('logos');
        $toId = $this->insertFolder('icons');
        $imageId = $this->insertImage($fromId, 'logo.png', 'png');
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, [$fromId, $toId]);

        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['folder_id' => $toId, 'name' => 'brand']]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(['icons', 'icons/brand.png', 'logos'], $this->mediaRootEntries());
    }

    public function testARestrictedUserCannotMoveAnImageToAFolderNotGranted(): void
    {
        $fromId = $this->insertFolder('logos');
        $toId = $this->insertFolder('icons');
        $imageId = $this->insertImage($fromId, 'logo.png', 'png');
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, [$fromId]);

        $response = $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['folder_id' => $toId]]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('[folder_id] This image folder does not exist or is not accessible.', $this->errorMessage($response));
        self::assertSame($fromId, $this->imageRow($imageId)['folder_id'] ?? null);
        self::assertSame(['icons', 'logos', 'logos/logo.png'], $this->mediaRootEntries());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideImagesOutOfReach(): iterable
    {
        yield 'in a folder not granted' => ['other', false];

        yield 'in a system folder, even for an admin' => ['centreon-map', true];
    }

    #[DataProvider('provideImagesOutOfReach')]
    public function testAnImageOutOfReachIsNotFound(string $folder, bool $asAdmin): void
    {
        $grantedId = $this->insertFolder('granted');
        $imageId = $this->insertImage($this->insertFolder($folder), 'logo.png', 'png');
        $asAdmin ? $this->login() : $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, [$grantedId]);

        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['name' => 'stolen']]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('logo.png', $this->imageRow($imageId)['img_path'] ?? null);
        self::assertFileExists($this->mediaPath($folder, 'logo.png'));
    }

    public function testALegacyImageStoredUnderAPathCanBeCommentedButNotRenamed(): void
    {
        $folderId = $this->insertFolder('logos');
        $this->writeMediaFile('logos', 'escape.png', 'png');
        $imageId = $this->insertImage($folderId, '../logos/escape.png', null);
        $this->login();

        $response = $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['name' => 'renamed']]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(40903, $this->errorCode($response));
        self::assertSame('The stored name of this image holds a path: it can only be commented or deleted.', $this->errorMessage($response));
        self::assertSame('../logos/escape.png', $this->imageRow($imageId)['img_path'] ?? null);
        self::assertSame(['logos', 'logos/escape.png'], $this->mediaRootEntries());

        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['comment' => 'Legacy']]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('Legacy', $this->imageRow($imageId)['img_comment'] ?? null);
    }

    public function testMovingIntoAndOutOfALegacyFolderUsesItsDirectory(): void
    {
        $logosId = $this->insertFolder('logos');
        $brandId = $this->insertFolder('Brand', directory: 'brand_dir');
        $imageId = $this->insertImage($logosId, 'logo.png', 'png');
        $this->login();

        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['folder_id' => $brandId]]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(['brand_dir', 'brand_dir/logo.png', 'logos'], $this->mediaRootEntries());

        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['folder_id' => $logosId]]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(['brand_dir', 'logos', 'logos/logo.png'], $this->mediaRootEntries());
    }

    public function testALegacyImageNameIsKeptUntilTheFileIsRenamed(): void
    {
        $logosId = $this->insertFolder('logos');
        $iconsId = $this->insertFolder('icons');
        $imageId = $this->insertImage($logosId, 'logo.png', 'png', imageName: 'Company logo');
        $this->login();

        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['comment' => 'Brand']]);
        $afterComment = $this->imageRow($imageId);
        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['folder_id' => $iconsId]]);
        $afterMove = $this->imageRow($imageId);
        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['name' => 'brand']]);
        $afterRename = $this->imageRow($imageId);

        self::assertSame('Company logo', $afterComment['img_name'] ?? null);
        self::assertSame('Company logo', $afterMove['img_name'] ?? null);
        self::assertSame(['brand', 'brand.png'], [$afterRename['img_name'] ?? null, $afterRename['img_path'] ?? null]);
    }

    public function testARestrictedUserChangesOnlyTheLinkOfAnImageLegacyLinkedToAFolderNotGrantedToo(): void
    {
        $otherId = $this->insertFolder('logos');
        $grantedId = $this->insertFolder('granted');
        $targetId = $this->insertFolder('target');
        $imageId = $this->insertImage($otherId, 'logo.png', 'theirs');
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $grantedId, 'img_img_id' => $imageId]);
        $this->writeMediaFile('granted', 'logo.png', 'mine');
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, [$grantedId, $targetId]);

        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['comment' => 'Brand']]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([$otherId, $grantedId], $this->linkedFolderIds($imageId), 'A comment touches no link.');

        $response = $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['name' => 'brand']]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(40910, $this->errorCode($response));
        self::assertSame('This image is linked to several folders: rename its files on the server, then synchronize the images.', $this->errorMessage($response));

        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['folder_id' => $targetId]]);
        self::assertResponseStatusCodeSame(204);

        self::assertSame([$otherId, $targetId], $this->linkedFolderIds($imageId));
        self::assertSame(['logo.png', 'Brand'], [$this->imageRow($imageId)['img_path'] ?? null, $this->imageRow($imageId)['img_comment'] ?? null]);
        self::assertSame(['granted', 'logos', 'logos/logo.png', 'target', 'target/logo.png'], $this->mediaRootEntries());
        self::assertSame('theirs', file_get_contents($this->mediaPath('logos', 'logo.png')));
        self::assertSame('mine', file_get_contents($this->mediaPath('target', 'logo.png')));
    }

    public function testMovingAnImageIntoAnotherFolderItIsLinkedToIsAConflictChangingNothing(): void
    {
        $logosId = $this->insertFolder('logos');
        $iconsId = $this->insertFolder('icons');
        $imageId = $this->insertImage($logosId, 'logo.png', 'png');
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $iconsId, 'img_img_id' => $imageId]);
        $this->writeMediaFile('icons', 'logo.png', 'png');
        $this->login();

        $response = $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['folder_id' => $iconsId]]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(40910, $this->errorCode($response));
        self::assertSame([$logosId, $iconsId], $this->linkedFolderIds($imageId));
        self::assertSame(['icons', 'icons/logo.png', 'logos', 'logos/logo.png'], $this->mediaRootEntries());
    }

    public function testAnAdminChangesAnImageWhoseOldestLinkIsASystemFolderLeavingThatLink(): void
    {
        $systemId = $this->insertFolder('ppm');
        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($systemId, 'logo.png', 'shipped');
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $folderId, 'img_img_id' => $imageId]);
        $this->writeMediaFile('logos', 'logo.png', 'png');
        $this->login();

        $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['comment' => 'Brand']]);
        self::assertResponseStatusCodeSame(204);
        $response = $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['name' => 'brand']]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(40910, $this->errorCode($response));

        self::assertSame('Brand', $this->imageRow($imageId)['img_comment'] ?? null);
        self::assertSame([$systemId, $folderId], $this->linkedFolderIds($imageId));
        self::assertSame('shipped', file_get_contents($this->mediaPath('ppm', 'logo.png')));
    }

    public function testMovingToAFolderWhoseDirectoryIsABrokenLinkIsAConflictChangingNothing(): void
    {
        $fromId = $this->insertFolder('logos');
        $toId = $this->insertFolder('mounted', withDirectory: false);
        symlink($this->mediaPath('unmounted'), $this->mediaPath('mounted'));
        $imageId = $this->insertImage($fromId, 'logo.png', 'png');
        $this->login();

        $response = $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['folder_id' => $toId]]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(40906, $this->errorCode($response));
        self::assertSame($fromId, $this->imageRow($imageId)['folder_id'] ?? null);
        self::assertFileExists($this->mediaPath('logos', 'logo.png'));
    }

    public function testRenamingAnImageWhoseFileIsMissingIsAConflict(): void
    {
        $imageId = $this->insertImage($this->insertFolder('logos'), 'gone.png', null);
        $this->login();

        $response = $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['name' => 'back']]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(40905, $this->errorCode($response));
        self::assertSame('gone.png', $this->imageRow($imageId)['img_path'] ?? null);
    }

    public function testMovingToAnUnknownFolderIsAFieldErrorChangingNothing(): void
    {
        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, 'logo.png', 'png');
        $this->login();

        $response = $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['folder_id' => 2_100_000_000]]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('[folder_id] This image folder does not exist or is not accessible.', $this->errorMessage($response));
        self::assertSame($folderId, $this->imageRow($imageId)['folder_id'] ?? null);
        self::assertSame(['logos', 'logos/logo.png'], $this->mediaRootEntries());
    }

    public function testAnUnknownImageIsNotFound(): void
    {
        $this->login();

        $this->request('PATCH', self::URI . '2100000000', self::PATCH + ['json' => ['name' => 'brand']]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testANameTakenInTheTargetFolderIsAConflict(): void
    {
        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, 'logo.png', 'mine');
        $this->insertImage($folderId, 'brand.png', 'theirs');
        $this->login();

        $response = $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['name' => 'brand']]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(40901, $this->errorCode($response));
        self::assertSame('logo.png', $this->imageRow($imageId)['img_path'] ?? null);
        self::assertSame('mine', file_get_contents($this->mediaPath('logos', 'logo.png')));
        self::assertSame('theirs', file_get_contents($this->mediaPath('logos', 'brand.png')));
    }

    #[DataProvider('provideMissingPageRights')]
    public function testItIsForbiddenWithoutThePageInReadAndWriteMode(?int $accessRight): void
    {
        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, 'logo.png', 'png');
        $this->loginAsImagesUser($accessRight, [$folderId]);

        $response = $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => ['name' => 'brand']]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to update images', $this->errorMessage($response));
        self::assertSame('logo.png', $this->imageRow($imageId)['img_path'] ?? null);
    }

    /**
     * @return iterable<string, array{?int}>
     */
    public static function provideMissingPageRights(): iterable
    {
        yield 'without the page' => [null];

        yield 'with the page read-only' => [self::ACL_ACCESS_READ_ONLY];
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidChanges(): iterable
    {
        yield 'a name with a second extension' => [['name' => 'logo.php'], '[name] The name may only contain letters, digits, "_" and "-".'];

        yield 'a name with a path' => [['name' => '../logo'], '[name] The name may only contain letters, digits, "_" and "-".'];

        yield 'a name with a trailing newline' => [['name' => "logo\n"], '[name] The name may only contain letters, digits, "_" and "-".'];

        yield 'a null name' => [['name' => null], '[name] This value cannot be null.'];

        yield 'a folder id of zero' => [['folder_id' => 0], '[folder_id] This value should be positive.'];
    }

    /**
     * @param array<string, mixed> $json
     */
    #[DataProvider('provideInvalidChanges')]
    public function testAnInvalidChangeChangesNothing(array $json, string $message): void
    {
        $imageId = $this->insertImage($this->insertFolder('logos'), 'logo.png', 'png');
        $this->login();

        $response = $this->request('PATCH', self::URI . $imageId, self::PATCH + ['json' => $json]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString($message, $this->errorMessage($response));
        self::assertSame(['logos', 'logos/logo.png'], $this->mediaRootEntries());
    }

    public function testABodyThatIsNotMergePatchIsAnUnsupportedMediaType(): void
    {
        $imageId = $this->insertImage($this->insertFolder('logos'), 'logo.png', 'png');
        $this->login();

        $this->request('PATCH', self::URI . $imageId, ['headers' => ['Content-Type' => 'text/plain'], 'body' => 'name=brand']);

        self::assertResponseStatusCodeSame(415);
    }

    /**
     * @return list<int> in the order the links were made
     */
    private function linkedFolderIds(int $imageId): array
    {
        /** @var list<int|string> $folderIds */
        $folderIds = $this->connection->fetchFirstColumn('SELECT dir_dir_parent_id FROM view_img_dir_relation WHERE img_img_id = ? ORDER BY vidr_id', [$imageId]);

        return array_map(intval(...), $folderIds);
    }
}
