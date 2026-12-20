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

use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\ImagesApiTestTrait;
use Tests\App\Shared\ApiTestCase;

/**
 * The HTTP wiring of the free space hint: on-premise only, for the users who may upload.
 */
final class GetMediaStorageProviderTest extends ApiTestCase
{
    use ImagesApiTestTrait;
    private const URI = '/api/administration/images/storage';

    /** @var array{mixed, mixed}|null IS_CLOUD_PLATFORM as found in ENV and SERVER before forceCloudPlatform() */
    private ?array $previousCloudPlatform = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpImages();
    }

    protected function tearDown(): void
    {
        if ($this->previousCloudPlatform !== null) {
            [$previousEnv, $previousServer] = $this->previousCloudPlatform;
            if ($previousEnv === null) {
                unset($_ENV['IS_CLOUD_PLATFORM']);
            } else {
                $_ENV['IS_CLOUD_PLATFORM'] = $previousEnv;
            }
            if ($previousServer === null) {
                unset($_SERVER['IS_CLOUD_PLATFORM']);
            } else {
                $_SERVER['IS_CLOUD_PLATFORM'] = $previousServer;
            }
        }
        $this->tearDownImages();
        parent::tearDown();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItTellsTheFreeSpaceOfTheDisk(): void
    {
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, []);

        $body = $this->request('GET', self::URI)->toArray();

        self::assertResponseIsSuccessful();
        self::assertIsInt($body['free_bytes']);
        self::assertGreaterThan(0, $body['free_bytes']);
    }

    public function testItIsForbiddenToReadOnlyUsers(): void
    {
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_ONLY, true);

        $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(403);
    }

    public function testItDoesNotExistOnCloud(): void
    {
        $this->previousCloudPlatform = [$_ENV['IS_CLOUD_PLATFORM'] ?? null, $_SERVER['IS_CLOUD_PLATFORM'] ?? null];
        $_ENV['IS_CLOUD_PLATFORM'] = $_SERVER['IS_CLOUD_PLATFORM'] = '1';
        $this->login();

        $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(404);
    }
}
