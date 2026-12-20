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
 * The HTTP wiring of showing one image: access gates, folder scope by id, and its references per kind.
 */
final class GetMediaImageProviderTest extends ApiTestCase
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
        $this->request('GET', self::URI . $this->insertImage($this->insertFolder('logos'), 'logo.png', 'png'));

        self::assertResponseStatusCodeSame(401);
    }

    public function testItShowsTheImageWithItsReferencesPerKind(): void
    {
        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, 'logo.png', 'png');
        $this->connection->insert('hostgroup', ['hg_name' => 'hg-' . bin2hex(random_bytes(4)), 'hg_icon_image' => $imageId]);
        $this->connection->insert('hostcategories', ['hc_name' => 'hc-' . bin2hex(random_bytes(4)), 'hc_alias' => 'category', 'icon_id' => $imageId]);
        $this->connection->insert('hostcategories', ['hc_name' => 'hs-' . bin2hex(random_bytes(4)), 'hc_alias' => 'severity', 'level' => 1, 'icon_id' => $imageId]);
        $this->connection->insert('service_categories', ['sc_name' => 'ss-' . bin2hex(random_bytes(4)), 'sc_description' => 'severity', 'level' => 2, 'icon_id' => $imageId]);
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_ONLY, [$folderId]);

        $response = $this->request('GET', self::URI . $imageId);

        self::assertResponseIsSuccessful();
        /** @var array{id: int, used_by: int, usages: array<string, int|string>} $body */
        $body = $response->toArray();
        self::assertSame($imageId, $body['id']);
        self::assertSame(4, $body['used_by']);
        self::assertSame([
            'host_icon' => 0,
            'host_status_map_image' => 0,
            'host_vrml_image' => 0,
            'service_icon' => 0,
            'host_group_icon' => 1,
            'host_category_icon' => 1,
            'host_severity_icon' => 1,
            'service_category_icon' => 0,
            'service_severity_icon' => 1,
            'dashboard_thumbnail' => 0,
        ], array_diff_key($body['usages'], ['@type' => true]));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideImagesOutOfReach(): iterable
    {
        yield 'in a folder not granted' => ['other', false];

        yield 'in a system folder, even for an admin' => ['ppm', true];
    }

    #[DataProvider('provideImagesOutOfReach')]
    public function testAnImageOutOfReachIsNotFound(string $folder, bool $asAdmin): void
    {
        $grantedId = $this->insertFolder('granted');
        $imageId = $this->insertImage($this->insertFolder($folder), 'logo.png', 'png');
        $asAdmin ? $this->login() : $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, [$grantedId]);

        $this->request('GET', self::URI . $imageId);

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnUnknownImageIsNotFound(): void
    {
        $this->login();

        $this->request('GET', self::URI . '2100000000');

        self::assertResponseStatusCodeSame(404);
    }

    public function testItIsForbiddenWithoutThePage(): void
    {
        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, 'logo.png', 'png');
        $this->loginAsImagesUser(null, [$folderId]);

        $this->request('GET', self::URI . $imageId);

        self::assertResponseStatusCodeSame(403);
    }
}
