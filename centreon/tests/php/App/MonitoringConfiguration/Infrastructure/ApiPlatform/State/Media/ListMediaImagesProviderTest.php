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
 * The HTTP wiring of listing the images: access gates, folder scope, system folders left out, filters, sort,
 * pagination, and the file and reference data.
 *
 * @phpstan-type ImageTypeAlias array{'@id': string, id: int, name: string, path: string, url: string, folder: array{id: int, name: string}, comment?: string, size?: int, updated_at?: string, used_by: int, usages?: mixed}
 * @phpstan-type ListingTypeAlias array{totalItems: int, member: list<ImageTypeAlias>}
 */
final class ListMediaImagesProviderTest extends ApiTestCase
{
    use ImagesApiTestTrait;
    private const URI = '/api/administration/images';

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

        $response = $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to list images', $this->errorMessage($response));
    }

    public function testItListsTheImagesOfTheUserFoldersByFolderThenName(): void
    {
        $logosId = $this->insertFolder('logos', 'Brand');
        $iconsId = $this->insertFolder('icons');
        $mapId = $this->insertFolder('centreon-map');
        $logoId = $this->insertImage($logosId, 'logo.png', 'abc', 'The logo');
        $this->insertImage($logosId, 'alpha.png', 'a');
        $this->insertImage($iconsId, 'zeta.png', 'z');
        $this->insertImage($mapId, 'map.png', 'm');
        $this->connection->insert('hostgroup', ['hg_name' => 'hg-' . bin2hex(random_bytes(4)), 'hg_icon_image' => $logoId]);
        $this->login();

        $response = $this->request('GET', self::URI);

        self::assertResponseIsSuccessful();
        /** @var ListingTypeAlias $body */
        $body = $response->toArray();
        self::assertSame(3, $body['totalItems']);
        self::assertSame(
            ['icons/zeta.png', 'logos/alpha.png', 'logos/logo.png'],
            array_map(static fn (array $image): string => $image['folder']['name'] . '/' . $image['path'], $body['member']),
        );
        /** @var array{'@id': string, name: string, url: string, folder: array{id: int, name: string}, comment: string, size: int, updated_at: string, used_by: int} $logo */
        $logo = $body['member'][2];
        self::assertSame("/api/administration/images/{$logoId}", $logo['@id']);
        self::assertSame('logo', $logo['name']);
        self::assertSame('/img/media/logos/logo.png', $logo['url']);
        self::assertSame(['id' => $logosId, 'name' => 'logos'], array_diff_key($logo['folder'], ['@type' => true]));
        self::assertSame('The logo', $logo['comment']);
        self::assertSame(3, $logo['size']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $logo['updated_at']);
        self::assertSame(1, $logo['used_by']);
        self::assertArrayNotHasKey('usages', $logo);
    }

    public function testALegacyFolderServesItsImagesFromItsDirectory(): void
    {
        $folderId = $this->insertFolder('Brand', directory: 'brand_dir');
        $this->insertImage($folderId, 'logo.png', 'abc');
        $this->login();

        $image = $this->members($this->request('GET', self::URI))[0];

        self::assertSame('/img/media/brand_dir/logo.png', $image['url']);
        self::assertSame(['id' => $folderId, 'name' => 'Brand'], array_diff_key((array) $image['folder'], ['@type' => true]));
        self::assertSame(3, $image['size']);
    }

    public function testLegacyRowsThatCannotBeShownAreLeftOutWithoutBreakingTheListing(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => 'cisco.v2', 'dir_alias' => 'cisco.v2']);
        $routerId = $this->insertImage((int) $this->connection->lastInsertId(), 'router.png', 'r');
        $this->connection->insert('view_img_dir', ['dir_name' => 'my icons', 'dir_alias' => 'my_icons']);
        $this->insertImage((int) $this->connection->lastInsertId(), 'switch.png', 's');
        $logosId = $this->insertFolder('logos');
        $this->insertImage($logosId, '../logos/escape.png', null);
        $spacedId = $this->insertImage($logosId, ' spaced.png ', 's');
        $this->insertImage($logosId, 'logo.png', 'l');
        $this->login();

        /** @var list<array{path: string, folder: array{name: string}, size?: int}> $members */
        $members = $this->members($this->request('GET', self::URI));

        self::assertResponseIsSuccessful();
        // the image in a folder whose directory no folder may have now, and the one whose stored name, once
        // trimmed, would name another file, are left out: no file operation could be offered on them
        self::assertSame(
            ['logos/../logos/escape.png', 'logos/logo.png', 'my_icons/switch.png'],
            array_map(static fn (array $image): string => $image['folder']['name'] . '/' . $image['path'], $members),
        );
        self::assertArrayNotHasKey('size', $members[0], 'A name holding a path names no file: no size is read for it.');
        foreach ([$routerId, $spacedId] as $hiddenId) {
            $this->request('GET', self::URI . "/{$hiddenId}");
            self::assertResponseStatusCodeSame(404);
        }
        // left as legacy stored them
        self::assertSame(' spaced.png ', $this->imageRow($spacedId)['img_path'] ?? null);
        self::assertSame('router.png', $this->imageRow($routerId)['img_path'] ?? null);
    }

    public function testAnImageWhoseFileIsMissingHasNoSizeNorTime(): void
    {
        $this->insertImage($this->insertFolder('logos'), 'gone.png', null);
        $this->login();

        /** @var ListingTypeAlias $body */
        $body = $this->request('GET', self::URI)->toArray();
        $image = $body['member'][0];

        self::assertSame('gone.png', $image['path']);
        self::assertArrayNotHasKey('size', $image);
        self::assertArrayNotHasKey('updated_at', $image);
        self::assertArrayNotHasKey('comment', $image);
    }

    public function testARestrictedUserSeesOnlyTheImagesOfTheFoldersTheyAreGranted(): void
    {
        $grantedId = $this->insertFolder('granted');
        $otherId = $this->insertFolder('other');
        $ppmId = $this->insertFolder('ppm');
        $this->insertImage($grantedId, 'mine.png', 'a');
        $this->insertImage($otherId, 'theirs.png', 'b');
        $this->insertImage($ppmId, 'pack.png', 'c');
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_ONLY, [$grantedId]);

        /** @var ListingTypeAlias $body */
        $body = $this->request('GET', self::URI)->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(['mine.png'], array_column($body['member'], 'path'));
    }

    public function testAUserWithoutImageFoldersSeesNothing(): void
    {
        $this->insertImage($this->insertFolder('logos'), 'logo.png', 'a');
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, []);

        /** @var ListingTypeAlias $body */
        $body = $this->request('GET', self::URI)->toArray();

        self::assertSame(0, $body['totalItems']);
    }

    /**
     * @return iterable<string, array{array<string, string>, list<string>}>
     */
    public static function provideFilters(): iterable
    {
        yield 'search on the file name' => [['search' => 'log'], ['logos/logo.png']];

        yield 'search on the folder name' => [['search' => 'icon'], ['icons/arrow.png', 'icons/zeta.png']];

        yield 'search wildcards taken literally' => [['search' => '%'], []];

        yield 'sort by name, descending' => [['sort[name]' => 'desc'], ['icons/zeta.png', 'logos/logo.png', 'icons/arrow.png']];

        yield 'sort by folder, descending' => [['sort[folder]' => 'desc', 'sort[name]' => 'asc'], ['logos/logo.png', 'icons/arrow.png', 'icons/zeta.png']];
    }

    /**
     * @param array<string, string> $query
     * @param list<string> $expected
     */
    #[DataProvider('provideFilters')]
    public function testItFiltersAndSorts(array $query, array $expected): void
    {
        $logosId = $this->insertFolder('logos');
        $iconsId = $this->insertFolder('icons');
        $this->insertImage($logosId, 'logo.png', 'a');
        $this->insertImage($iconsId, 'zeta.png', 'z');
        $this->insertImage($iconsId, 'arrow.png', 'r');
        $this->login();

        /** @var ListingTypeAlias $body */
        $body = $this->request('GET', self::URI, ['query' => $query])->toArray();

        self::assertSame($expected, array_map(static fn (array $image): string => $image['folder']['name'] . '/' . $image['path'], $body['member']));
    }

    public function testFoldersShownAlikeNeverInterleaveTheirImages(): void
    {
        // two legacy folders whose names differ by case only, which the database compares alike
        $upperId = $this->insertFolder('Logos', directory: 'Logos');
        $lowerId = $this->insertFolder('logos', directory: 'logos');
        $this->insertImage($upperId, 'b.png', 'x');
        $this->insertImage($lowerId, 'a.png', 'x');
        $this->insertImage($upperId, 'c.png', 'x');
        $this->login();

        /** @var list<array{folder: array{id: int}}> $members */
        $members = $this->members($this->request('GET', self::URI, ['query' => ['search' => 'ogos']]));

        $folderIds = array_map(static fn (array $image): int => $image['folder']['id'], $members);
        self::assertSame([$upperId, $upperId, $lowerId], $folderIds);
    }

    public function testItFiltersByFolder(): void
    {
        $logosId = $this->insertFolder('logos');
        $this->insertImage($logosId, 'logo.png', 'a');
        $this->insertImage($this->insertFolder('icons'), 'arrow.png', 'r');
        $this->login();

        /** @var ListingTypeAlias $body */
        $body = $this->request('GET', self::URI, ['query' => ['folder_id' => (string) $logosId]])->toArray();

        self::assertSame(['logo.png'], array_column($body['member'], 'path'));
    }

    public function testItPaginates(): void
    {
        $folderId = $this->insertFolder('logos');
        foreach (['a.png', 'b.png', 'c.png'] as $filename) {
            $this->insertImage($folderId, $filename, 'x');
        }
        $this->login();

        /** @var ListingTypeAlias $body */
        $body = $this->request('GET', self::URI, ['query' => ['page' => '2', 'itemsPerPage' => '2']])->toArray();

        self::assertSame(3, $body['totalItems']);
        self::assertSame(['c.png'], array_column($body['member'], 'path'));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function provideInvalidParameters(): iterable
    {
        yield 'an unknown sort field' => [['sort[size]' => 'asc']];

        yield 'a folder id that is not a number' => [['folder_id' => 'abc']];
    }

    /**
     * @param array<string, string> $query
     */
    #[DataProvider('provideInvalidParameters')]
    public function testAnInvalidParameterIsABadRequest(array $query): void
    {
        $this->login();

        $this->request('GET', self::URI, ['query' => $query]);

        self::assertResponseStatusCodeSame(400);
    }
}
