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

/**
 * The HTTP wiring of listing and showing the image folders: access gates, folder scope, system folders left out,
 * image counts and references.
 *
 * @phpstan-type FolderTypeAlias array{'@id': string, id: int, name: string, comment?: string, image_count: int, used_by: int}
 * @phpstan-type ListingTypeAlias array{totalItems: int, member: list<FolderTypeAlias>}
 */
final class ListMediaFoldersProviderTest extends ApiTestCase
{
    use ImagesApiTestTrait;
    private const URI = '/api/administration/images/folders';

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
        $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItIsForbiddenWithoutThePage(): void
    {
        $this->loginAsImagesUser(null, true);

        $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(403);
    }

    public function testItListsTheUserFoldersByNameWithTheirImageCountAndReferences(): void
    {
        $logosId = $this->insertFolder('logos', 'Brand images');
        $emptyId = $this->insertFolder('empty');
        $this->insertFolder('ppm');
        $logoId = $this->insertImage($logosId, 'logo.png', 'a');
        $this->insertImage($logosId, 'other.png', 'b');
        $this->connection->insert('hostgroup', ['hg_name' => 'hg-' . bin2hex(random_bytes(4)), 'hg_icon_image' => $logoId]);
        $this->connection->insert('hostgroup', ['hg_name' => 'hg-' . bin2hex(random_bytes(4)), 'hg_icon_image' => $logoId]);
        $this->login();

        /** @var ListingTypeAlias $body */
        $body = $this->request('GET', self::URI)->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(['empty', 'logos'], array_column($body['member'], 'name'));
        self::assertSame("/api/administration/images/folders/{$emptyId}", $body['member'][0]['@id']);
        self::assertSame(
            ['id' => $logosId, 'name' => 'logos', 'comment' => 'Brand images', 'image_count' => 2, 'used_by' => 2],
            array_intersect_key($body['member'][1], array_flip(['id', 'name', 'comment', 'image_count', 'used_by'])),
        );
        self::assertSame(0, $body['member'][0]['image_count']);
    }

    public function testTheFoldersComeInTheOrderOfTheImagesSortedByFolder(): void
    {
        // a legacy folder shown under its directory, "aa_icons", though its name sorts last
        $this->connection->insert('view_img_dir', ['dir_name' => 'zz icons', 'dir_alias' => 'aa_icons']);
        $legacyId = (int) $this->connection->lastInsertId();
        mkdir($this->mediaPath('aa_icons'));
        $plainId = $this->insertFolder('mm_logos');
        $this->insertImage($legacyId, 'a.png', 'x');
        $this->insertImage($plainId, 'b.png', 'x');
        $this->login();

        /** @var list<array{id: int}> $folders */
        $folders = $this->members($this->request('GET', self::URI));
        /** @var list<array{folder: array{id: int}}> $images */
        $images = $this->members($this->request('GET', '/api/administration/images', ['query' => ['sort[folder]' => 'asc']]));

        self::assertSame([$legacyId, $plainId], array_column($folders, 'id'));
        self::assertSame([$legacyId, $plainId], array_values(array_unique(array_map(static fn (array $image): int => $image['folder']['id'], $images))));
    }

    public function testTheImageCountIsTheNumberOfImagesListed(): void
    {
        $folderId = $this->insertFolder('logos');
        $this->insertImage($folderId, 'shown.png', 'x');
        $this->insertImage($folderId, ' spaced.png', null);
        $this->login();

        /** @var list<array{image_count: int}> $folders */
        $folders = $this->members($this->request('GET', self::URI));

        self::assertSame([1], array_column($folders, 'image_count'));
    }

    public function testARestrictedUserSeesOnlyTheFoldersTheyAreGranted(): void
    {
        $grantedId = $this->insertFolder('granted');
        $this->insertFolder('other');
        $this->insertFolder('dashboards');
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_ONLY, [$grantedId]);

        /** @var ListingTypeAlias $body */
        $body = $this->request('GET', self::URI)->toArray();

        self::assertSame(['granted'], array_column($body['member'], 'name'));
    }

    public function testItSearchesByName(): void
    {
        $this->insertFolder('logos');
        $this->insertFolder('icons');
        $this->login();

        /** @var ListingTypeAlias $body */
        $body = $this->request('GET', self::URI, ['query' => ['search' => 'ico']])->toArray();

        self::assertSame(['icons'], array_column($body['member'], 'name'));
    }

    public function testItShowsOneFolder(): void
    {
        $folderId = $this->insertFolder('logos');
        $this->insertImage($folderId, 'logo.png', 'a');
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_ONLY, [$folderId]);

        /** @var FolderTypeAlias $body */
        $body = $this->request('GET', self::URI . '/' . $folderId)->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(['logos', 1, 0], [$body['name'], $body['image_count'], $body['used_by']]);
    }

    public function testShowingAFolderIsForbiddenWithoutThePage(): void
    {
        $folderId = $this->insertFolder('logos');
        $this->loginAsImagesUser(null, true);

        $response = $this->request('GET', self::URI . '/' . $folderId);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to view image folders', $this->errorMessage($response));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideFoldersOutOfReach(): iterable
    {
        yield 'a folder not granted' => ['other', false];

        yield 'a system folder, even for an admin' => ['centreon-map', true];
    }

    #[DataProvider('provideFoldersOutOfReach')]
    public function testAFolderOutOfReachIsNotFound(string $folder, bool $asAdmin): void
    {
        $grantedId = $this->insertFolder('granted');
        $folderId = $this->insertFolder($folder);
        $asAdmin ? $this->login() : $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, [$grantedId]);

        $this->request('GET', self::URI . '/' . $folderId);

        self::assertResponseStatusCodeSame(404);
    }
}
