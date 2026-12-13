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
use Tests\App\MonitoringConfiguration\Infrastructure\ImageFixtures;
use Tests\App\Shared\ApiTestCase;

/**
 * The HTTP wiring of synchronizing the database with the media root: who may run it, and what it changes on a
 * real database and disk. The registration rules are pinned by the handler's unit test.
 */
final class SynchronizeMediaProcessorTest extends ApiTestCase
{
    use ImagesApiTestTrait;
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
        $this->request('POST', self::URI);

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

        $response = $this->request('POST', self::URI);

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['folders_added' => 2, 'images_added' => 3, 'images_removed' => 1, 'files_skipped' => 3],
            array_intersect_key($response->toArray(), array_flip(['folders_added', 'images_added', 'images_removed', 'files_skipped'])),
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

    public function testASecondRunChangesNothing(): void
    {
        $this->writeMediaFile('logos', 'logo.png', ImageFixtures::png());
        $this->login();

        $this->request('POST', self::URI);
        $body = $this->request('POST', self::URI)->toArray();

        self::assertSame([0, 0, 0, 0], [$body['folders_added'], $body['images_added'], $body['images_removed'], $body['files_skipped']]);
    }

    public function testAUserWithAccessToAllFoldersMaySynchronize(): void
    {
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, true);

        $this->request('POST', self::URI);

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

        $response = $this->request('POST', self::URI);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to synchronize images', $this->errorMessage($response));
        self::assertSame(0, $this->countImagesNamed('logo.png'));
    }
}
