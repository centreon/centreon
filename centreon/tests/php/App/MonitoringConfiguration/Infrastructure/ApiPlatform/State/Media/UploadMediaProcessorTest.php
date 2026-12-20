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

use App\Shared\Infrastructure\ApiPlatform\SameOriginRequestListener;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\ImagesApiTestTrait;
use Tests\App\MonitoringConfiguration\Infrastructure\ImageFixtures;
use Tests\App\Shared\ApiTestCase;

/**
 * The HTTP wiring of uploading an image: multipart reading, access gates, each refusal, and what reaches the
 * database and the media root. The validation rules themselves are pinned by the unit tests.
 */
final class UploadMediaProcessorTest extends ApiTestCase
{
    use ImagesApiTestTrait;

    /** The header a same-origin page sends, required by the writes a cross-site form could send. */
    private const SAME_ORIGIN = ['headers' => [SameOriginRequestListener::HEADER => SameOriginRequestListener::HEADER_VALUE]];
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
        $folderId = $this->insertFolder('logos');

        $this->request('POST', self::URI, self::multipart(['folder_id' => (string) $folderId], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]));

        self::assertResponseStatusCodeSame(401);
    }

    public function testItStoresTheImageInTheFolder(): void
    {
        $folderId = $this->insertFolder('logos');
        $png = ImageFixtures::png();
        $this->login();

        $response = $this->request('POST', self::URI, self::multipart(
            ['folder_id' => (string) $folderId, 'comment' => 'Company logo'],
            ['file' => $this->uploadedFile('logo.png', $png, 'image/png')],
        ));

        self::assertResponseStatusCodeSame(201);
        /** @var array{id: int, name: string, path: string, url: string, folder: array{id: int, name: string}, comment: string, size: int, updated_at?: string, used_by: int, usages?: mixed} $body */
        $body = $response->toArray();
        self::assertSame('logo', $body['name']);
        self::assertSame('logo.png', $body['path']);
        self::assertSame('/img/media/logos/logo.png', $body['url']);
        self::assertSame($folderId, $body['folder']['id']);
        self::assertSame('logos', $body['folder']['name']);
        self::assertSame('Company logo', $body['comment']);
        self::assertSame(mb_strlen($png), $body['size']);
        self::assertArrayHasKey('updated_at', $body);
        self::assertSame(0, $body['used_by']);
        self::assertArrayNotHasKey('usages', $body);

        self::assertSame(['img_name' => 'logo', 'img_path' => 'logo.png', 'img_comment' => 'Company logo', 'folder_id' => $folderId], $this->imageRow($body['id']));
        self::assertSame($png, file_get_contents($this->mediaPath('logos', 'logo.png')));
        self::assertSame(['logos', 'logos/logo.png'], $this->mediaRootEntries(), 'No temporary file is left behind.');
    }

    public function testItNamesTheImageAfterTheSanitizedFileName(): void
    {
        $folderId = $this->insertFolder('logos');
        $this->login();

        $response = $this->request('POST', self::URI, self::multipart(
            ['folder_id' => (string) $folderId],
            ['file' => $this->uploadedFile('../Écran principal.php.PNG', ImageFixtures::png())],
        ));

        self::assertResponseStatusCodeSame(201);
        self::assertSame('Ecran_principal_php.png', $response->toArray()['path']);
        self::assertFileExists($this->mediaPath('logos', 'Ecran_principal_php.png'));
    }

    public function testItStoresAnSvgImageRidOfItsScripts(): void
    {
        $folderId = $this->insertFolder('logos');
        $this->login();

        $this->request('POST', self::URI, self::multipart(['folder_id' => (string) $folderId], ['file' => $this->uploadedFile('chart.svg', ImageFixtures::svgWithScript())]));

        self::assertResponseStatusCodeSame(201);
        $stored = (string) file_get_contents($this->mediaPath('logos', 'chart.svg'));
        self::assertStringContainsString('<svg', $stored);
        self::assertStringNotContainsString('script', $stored);
        self::assertStringNotContainsString('onclick', $stored);
    }

    public function testARestrictedUserUploadsIntoAFolderTheyAreGranted(): void
    {
        $folderId = $this->insertFolder('granted');
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, [$folderId]);

        $this->request('POST', self::URI, self::multipart(['folder_id' => (string) $folderId], ['file' => $this->uploadedFile('logo.gif', ImageFixtures::gif())]));

        self::assertResponseStatusCodeSame(201);
        self::assertFileExists($this->mediaPath('granted', 'logo.gif'));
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
        $this->loginAsImagesUser($accessRight, [$folderId]);

        $response = $this->request('POST', self::URI, self::multipart(['folder_id' => (string) $folderId], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]));

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to upload images', $this->errorMessage($response));
        self::assertSame(['logos'], $this->mediaRootEntries());
        self::assertSame(0, $this->countImagesNamed('logo.png'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnreachableFolders(): iterable
    {
        yield 'a folder not granted' => ['other'];

        yield 'a system folder' => ['ppm'];
    }

    #[DataProvider('provideUnreachableFolders')]
    public function testARestrictedUserCannotUploadIntoAFolderOutOfReach(string $folder): void
    {
        $grantedId = $this->insertFolder('granted');
        $folderId = $this->insertFolder($folder);
        // a system folder is in every user's scope: it is refused for being a system folder
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, [$grantedId]);

        $response = $this->request('POST', self::URI, self::multipart(['folder_id' => (string) $folderId], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]));

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('[folder_id] This image folder does not exist or is not accessible.', $this->errorMessage($response));
        self::assertSame(0, $this->countImagesNamed('logo.png'));
        self::assertFileDoesNotExist($this->mediaPath($folder, 'logo.png'));
    }

    public function testAnAdminCannotUploadIntoASystemFolder(): void
    {
        $folderId = $this->insertFolder('dashboards');
        $this->login();

        $this->request('POST', self::URI, self::multipart(['folder_id' => (string) $folderId], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]));

        self::assertResponseStatusCodeSame(422);
        self::assertFileDoesNotExist($this->mediaPath('dashboards', 'logo.png'));
    }

    public function testAFolderAdminUploadsIntoANewFolder(): void
    {
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, true);

        $response = $this->request('POST', self::URI, self::multipart(['folder_name' => 'brand-new'], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]));

        self::assertResponseStatusCodeSame(201);
        $folderId = $this->connection->fetchOne("SELECT dir_id FROM view_img_dir WHERE dir_name = 'brand-new'");
        /** @var array{folder: array{id: int}} $body */
        $body = $response->toArray();
        self::assertIsNumeric($folderId);
        self::assertSame((int) $folderId, $body['folder']['id']);
        self::assertSame(['brand-new', 'brand-new/index.html', 'brand-new/logo.png'], $this->mediaRootEntries());
    }

    public function testAFolderNameOfAnExistingFolderUploadsIntoIt(): void
    {
        $folderId = $this->insertFolder('existing');
        $this->login();

        $response = $this->request('POST', self::URI, self::multipart(['folder_name' => 'existing'], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]));

        self::assertResponseStatusCodeSame(201);
        /** @var array{folder: array{id: int}} $body */
        $body = $response->toArray();
        self::assertSame($folderId, $body['folder']['id']);
        self::assertSame('1', $this->fetchString("SELECT COUNT(*) FROM view_img_dir WHERE dir_name = 'existing'"));
    }

    public function testAUserWithoutAccessToAllFoldersCannotCreateAFolder(): void
    {
        $grantedId = $this->insertFolder('granted');
        $this->loginAsImagesUser(self::ACL_ACCESS_READ_WRITE, [$grantedId]);

        $response = $this->request('POST', self::URI, self::multipart(['folder_name' => 'brand-new'], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]));

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to create image folders', $this->errorMessage($response));
        self::assertFalse($this->connection->fetchOne("SELECT dir_id FROM view_img_dir WHERE dir_name = 'brand-new'"));
        self::assertSame(['granted'], $this->mediaRootEntries());
    }

    public function testAnImageOfTheSameNameIsAConflict(): void
    {
        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, 'logo.png', 'former', 'Former comment');
        $this->login();

        $response = $this->request('POST', self::URI, self::multipart(['folder_id' => (string) $folderId], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]));

        self::assertResponseStatusCodeSame(409);
        self::assertSame(40901, $this->errorCode($response));
        self::assertSame('An image named "logo.png" already exists in this folder.', $this->errorMessage($response));
        self::assertSame('former', file_get_contents($this->mediaPath('logos', 'logo.png')));
        self::assertSame(1, $this->countImagesNamed('logo.png'));
        self::assertSame('Former comment', $this->imageRow($imageId)['img_comment'] ?? null);
    }

    public function testOverwritingReplacesTheFileAndKeepsTheImage(): void
    {
        $folderId = $this->insertFolder('logos');
        $imageId = $this->insertImage($folderId, 'logo.png', 'former', 'Kept comment');
        $png = ImageFixtures::png(8, 8);
        $this->login();

        $response = $this->request('POST', self::URI, self::multipart(
            ['folder_id' => (string) $folderId, 'overwrite' => 'true'],
            ['file' => $this->uploadedFile('logo.png', $png)],
        ));

        self::assertResponseStatusCodeSame(201);
        self::assertSame($imageId, $response->toArray()['id']);
        self::assertSame($png, file_get_contents($this->mediaPath('logos', 'logo.png')));
        self::assertSame(1, $this->countImagesNamed('logo.png'));
        self::assertSame('Kept comment', $this->imageRow($imageId)['img_comment'] ?? null);
    }

    /**
     * @return iterable<string, array{array<string, string>, ?string, string, int, string}>
     */
    public static function provideRefusedUploads(): iterable
    {
        yield 'PHP code renamed .png' => [[], 'shell.png', 'php', 422, '[file] The content of the file is not a PNG image.'];

        yield 'PHP code as .svg' => [[], 'shell.svg', 'php', 422, '[file] The content of the file is not a SVG image.'];

        yield 'a JPEG image named .png' => [[], 'photo.png', 'jpeg', 422, '[file] The content of the file is not a PNG image.'];

        yield 'a corrupt PNG image' => [[], 'broken.png', 'truncated', 422, '[file] The image could not be decoded.'];

        yield 'a file over 2,000,000 bytes' => [[], 'big.png', 'oversized', 422, '[file] The file is larger than 2,000,000 bytes.'];

        yield 'an empty file' => [[], 'empty.png', 'empty', 422, '[file] The file is empty.'];

        yield 'a PHP extension' => [[], 'shell.php', 'png', 422, '[file] The file must be a PNG, JPEG, GIF or SVG image.'];

        yield 'an archive' => [[], 'images.zip', 'png', 422, '[file] The file must be a PNG, JPEG, GIF or SVG image.'];

        yield 'a name of symbols only' => [[], '@@@.png', 'png', 422, '[file] The file name must contain at least one letter or digit.'];

        yield 'no file' => [[], null, 'png', 422, '[file] A file is required.'];

        yield 'no folder' => [['folder_id' => ''], 'logo.png', 'png', 422, 'Send either "folder_id" or "folder_name".'];

        yield 'both folders' => [['folder_name' => 'other'], 'logo.png', 'png', 422, 'Send either "folder_id" or "folder_name".'];

        yield 'a folder id that is not a number' => [['folder_id' => 'abc'], 'logo.png', 'png', 422, '[folder_id] The folder id must be a positive integer.'];

        yield 'a reserved folder name' => [['folder_id' => '', 'folder_name' => 'ppm'], 'logo.png', 'png', 422, '[folder_name] This folder name is reserved.'];

        yield 'a folder name with a slash' => [['folder_id' => '', 'folder_name' => '../etc'], 'logo.png', 'png', 422, '[folder_name] The folder name may only contain letters, digits, "_" and "-".'];

        yield 'a folder name with a trailing newline' => [['folder_id' => '', 'folder_name' => "logos\n"], 'logo.png', 'png', 422, '[folder_name] The folder name may only contain letters, digits, "_" and "-".'];

        yield 'an overwrite that is not a boolean' => [['overwrite' => 'maybe'], 'logo.png', 'png', 422, '[overwrite] The overwrite field must be true or false.'];
    }

    /**
     * @param array<string, string> $fields replace or add to folder_id of the folder
     */
    #[DataProvider('provideRefusedUploads')]
    public function testARefusedUploadWritesNothing(array $fields, ?string $clientName, string $content, int $status, string $message): void
    {
        $folderId = $this->insertFolder('logos');
        $this->login();
        $bytes = match ($content) {
            'php' => ImageFixtures::php(),
            'jpeg' => ImageFixtures::jpeg(),
            'truncated' => ImageFixtures::truncatedPng(),
            'oversized' => ImageFixtures::png() . str_repeat("\0", 2_000_001),
            'empty' => '',
            default => ImageFixtures::png(),
        };
        $files = $clientName === null ? [] : ['file' => $this->uploadedFile($clientName, $bytes)];

        $response = $this->request('POST', self::URI, self::multipart(array_filter([...['folder_id' => (string) $folderId], ...$fields], static fn (string $value): bool => $value !== ''), $files));

        self::assertResponseStatusCodeSame($status);
        self::assertStringContainsString($message, $this->errorMessage($response));
        self::assertStringNotContainsString((string) $this->mediaRoot, $response->getContent(false));
        self::assertSame(['logos'], $this->mediaRootEntries());
        self::assertSame('0', $this->fetchString('SELECT COUNT(*) FROM view_img_dir_relation WHERE dir_dir_parent_id = ?', [$folderId]));
    }

    public function testACrossSitePreflightGetsNeitherTheHeaderNorTheCredentials(): void
    {
        $response = $this->request('OPTIONS', self::URI, ['headers' => [
            'Origin' => 'https://attacker.example',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'x-requested-with',
        ]]);

        $headers = $response->getHeaders(false);
        self::assertStringNotContainsStringIgnoringCase('x-requested-with', implode(',', $headers['access-control-allow-headers'] ?? []));
        self::assertNotSame(['true'], $headers['access-control-allow-credentials'] ?? null);
    }

    public function testItIsRefusedWithoutTheSameOriginHeader(): void
    {
        $folderId = $this->insertFolder('logos');
        $this->login();
        $options = self::multipart(['folder_id' => (string) $folderId], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]);
        unset($options['headers'][SameOriginRequestListener::HEADER]);

        $response = $this->request('POST', self::URI, $options);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('This request must be sent with the "X-Requested-With: XMLHttpRequest" header.', $this->errorMessage($response));
        self::assertSame(['logos'], $this->mediaRootEntries());
        self::assertSame(0, $this->countImagesNamed('logo.png'));
    }

    public function testANewFolderNameTakenByADirectoryOnDiskIsAFieldError(): void
    {
        mkdir($this->mediaPath('stray'));
        $this->login();

        $response = $this->request('POST', self::URI, self::multipart(['folder_name' => 'stray'], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]));

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('[folder_name] A directory named "stray" already exists on disk: synchronize the images first.', $this->errorMessage($response));
        self::assertFalse($this->connection->fetchOne("SELECT dir_id FROM view_img_dir WHERE dir_name = 'stray'"));
        self::assertSame(['stray'], $this->mediaRootEntries());
    }

    public function testAFolderNameDifferingByCaseFromASystemFolderIsAFieldError(): void
    {
        $this->insertFolder('dashboards');
        $this->login();

        $response = $this->request('POST', self::URI, self::multipart(['folder_name' => 'Dashboards'], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]));

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('[folder_name] The folder name "dashboards" is reserved.', $this->errorMessage($response));
        self::assertSame(['dashboards'], $this->mediaRootEntries());
    }

    public function testALegacyFolderReceivesTheFileInItsDirectory(): void
    {
        $folderId = $this->insertFolder('Brand', directory: 'brand_dir');
        $this->login();

        $response = $this->request('POST', self::URI, self::multipart(['folder_id' => (string) $folderId], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]));

        self::assertResponseStatusCodeSame(201);
        /** @var array{url: string, folder: array{name: string}} $body */
        $body = $response->toArray();
        self::assertSame('/img/media/brand_dir/logo.png', $body['url']);
        self::assertSame('Brand', $body['folder']['name']);
        self::assertSame(['brand_dir', 'brand_dir/logo.png'], $this->mediaRootEntries());
    }

    public function testAFolderWhoseDirectoryIsABrokenLinkIsAConflictWritingNothing(): void
    {
        $folderId = $this->insertFolder('mounted', withDirectory: false);
        // a disk not mounted yet
        symlink($this->mediaPath('unmounted'), $this->mediaPath('mounted'));
        $this->login();

        $response = $this->request('POST', self::URI, self::multipart(['folder_id' => (string) $folderId], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]));

        self::assertResponseStatusCodeSame(409);
        self::assertSame(40906, $this->errorCode($response));
        self::assertSame('The directory of this folder is a link that leads to no reachable directory, such as a disk not mounted: restore what it points to, or remove the link.', $this->errorMessage($response));
        self::assertSame(0, $this->countImagesNamed('logo.png'));
        self::assertFileDoesNotExist($this->mediaPath('unmounted'));
    }

    public function testAFailedWriteRegistersNothingAndLeavesNoTemporaryFile(): void
    {
        $folderId = $this->insertFolder('logos');
        // a directory in the way makes the final rename fail, whoever runs the test
        mkdir($this->mediaPath('logos', 'logo.png'));
        $this->login();

        $this->request('POST', self::URI, self::multipart(['folder_id' => (string) $folderId], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]));

        self::assertResponseStatusCodeSame(500);
        self::assertSame(0, $this->countImagesNamed('logo.png'));
        self::assertSame(['logos', 'logos/logo.png'], $this->mediaRootEntries());
    }

    public function testAFolderThatCannotBeWrittenRegistersNothing(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('Root writes into any directory.');
        }

        $folderId = $this->insertFolder('logos');
        chmod($this->mediaPath('logos'), 0o555);
        $this->login();

        try {
            $this->request('POST', self::URI, self::multipart(['folder_id' => (string) $folderId], ['file' => $this->uploadedFile('logo.png', ImageFixtures::png())]));
        } finally {
            chmod($this->mediaPath('logos'), 0o775);
        }

        self::assertResponseStatusCodeSame(500);
        self::assertSame(0, $this->countImagesNamed('logo.png'));
        self::assertSame(['logos'], $this->mediaRootEntries());
    }

    public function testABodyThatIsNotAMultipartFormIsAnUnsupportedMediaType(): void
    {
        $this->insertFolder('logos');
        $this->login();

        $this->request('POST', self::URI, self::SAME_ORIGIN + ['json' => ['folder_id' => 1]]);

        self::assertResponseStatusCodeSame(415);
        self::assertSame(['logos'], $this->mediaRootEntries());
    }
}
