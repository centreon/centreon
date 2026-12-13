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
 * The HTTP wiring of creating, renaming and deleting image folders: who may, conflicts, and the directory
 * following its row.
 */
final class CreateMediaFolderProcessorTest extends ApiTestCase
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
        $this->request('POST', self::URI, ['json' => ['name' => 'logos']]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItCreatesTheFolderAndItsDirectory(): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => ['name' => 'logos', 'comment' => 'Brand']]);

        self::assertResponseStatusCodeSame(201);
        $body = $response->toArray();
        self::assertSame(['logos', 'Brand', 0, 0], [$body['name'], $body['comment'], $body['image_count'], $body['used_by']]);
        self::assertSame(
            ['dir_name' => 'logos', 'dir_alias' => 'logos', 'dir_comment' => 'Brand'],
            $this->connection->fetchAssociative('SELECT dir_name, dir_alias, dir_comment FROM view_img_dir WHERE dir_id = ?', [$body['id']]),
        );
        self::assertSame(['logos', 'logos/index.html'], $this->mediaRootEntries());
    }

    public function testAUserWithAccessToAllFoldersMayCreateOne(): void
    {
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, true);

        $this->request('POST', self::URI, ['json' => ['name' => 'logos']]);

        self::assertResponseStatusCodeSame(201);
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
        $this->loginAsImagesUser($accessRight, $allFolders ? true : []);

        $response = $this->request('POST', self::URI, ['json' => ['name' => 'logos']]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to manage image folders', $this->errorMessage($response));
        self::assertSame([], $this->mediaRootEntries());
    }

    /**
     * @return iterable<string, array{string, bool, int}>
     */
    public static function provideConflicts(): iterable
    {
        yield 'a folder of the same name' => ['logos', true, 409];

        yield 'a folder of the same name in another case' => ['LOGOS', true, 409];

        yield 'a directory nobody registered' => ['stray', false, 422];
    }

    #[DataProvider('provideConflicts')]
    public function testAnExistingNameIsAConflict(string $name, bool $registered, int $status): void
    {
        $registered ? $this->insertFolder('logos') : mkdir($this->mediaPath('stray'));
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => ['name' => $name]]);

        self::assertResponseStatusCodeSame($status);
        if ($status === 409) {
            self::assertSame(40902, $this->errorCode($response));
        }
        self::assertSame($registered ? '1' : '0', $this->fetchString('SELECT COUNT(*) FROM view_img_dir WHERE LOWER(dir_name) = LOWER(?)', [$name]));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideBodiesThatAreNotJson(): iterable
    {
        yield 'plain text' => ['text/plain', 'logos'];

        yield 'a form' => ['application/x-www-form-urlencoded', 'name=logos'];
    }

    public function testANameTakenByALegacyFolderThatCannotBeShownIsAConflict(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => 'cisco', 'dir_alias' => 'cisco.v2']);
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => ['name' => 'cisco']]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(40902, $this->errorCode($response));
        self::assertSame('1', $this->fetchString("SELECT COUNT(*) FROM view_img_dir WHERE dir_name = 'cisco'"));
        self::assertSame([], $this->mediaRootEntries());
    }

    #[DataProvider('provideBodiesThatAreNotJson')]
    public function testABodyThatIsNotJsonIsAnUnsupportedMediaType(string $contentType, string $body): void
    {
        $this->login();

        $this->request('POST', self::URI, ['headers' => ['Content-Type' => $contentType], 'body' => $body]);

        self::assertResponseStatusCodeSame(415);
        self::assertFalse($this->connection->fetchOne("SELECT dir_id FROM view_img_dir WHERE dir_name = 'logos'"));
        self::assertSame([], $this->mediaRootEntries());
    }

    public function testADirectoryOnlyOnDiskIsAFieldErrorChangingNothing(): void
    {
        $this->writeMediaFile('stray', 'loose.png', 'png');
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => ['name' => 'stray']]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('[name] A directory named "stray" already exists on disk: synchronize the images first.', $this->errorMessage($response));
        self::assertFalse($this->connection->fetchOne("SELECT dir_id FROM view_img_dir WHERE dir_name = 'stray'"));
        self::assertSame(['stray', 'stray/loose.png'], $this->mediaRootEntries());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidFolders(): iterable
    {
        yield 'a reserved name' => [['name' => 'dashboards'], '[name] This folder name is reserved.'];

        yield 'a path' => [['name' => '../etc'], '[name] The folder name may only contain letters, digits, "_" and "-".'];

        yield 'a name with a trailing newline' => [['name' => "logos\n"], '[name] The folder name may only contain letters, digits, "_" and "-".'];

        yield 'a blank name' => [['name' => ''], '[name] This value should not be blank.'];
    }

    /**
     * @param array<string, mixed> $json
     */
    #[DataProvider('provideInvalidFolders')]
    public function testAnInvalidFolderIsRefused(array $json, string $message): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => $json]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString($message, $this->errorMessage($response));
        self::assertSame([], $this->mediaRootEntries());
    }
}
