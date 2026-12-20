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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform;

use App\Shared\Infrastructure\ApiPlatform\SameOriginRequestListener;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Tests\App\MonitoringConfiguration\Infrastructure\TemporaryMediaRoot;
use Webmozart\Assert\Assert;

/**
 * Logs in non-admin users holding the Administration > Images page with some image folders, and points the API to
 * a temporary media root (needs ApiTestCase).
 */
trait ImagesApiTestTrait
{
    use TemporaryMediaRoot;

    // topology pages whose hierarchy builds ROLE_ADMINISTRATION_IMAGES_R[W] (www/install/insertTopology.sql)
    private const IMAGES_TOPOLOGY_PAGES = [5, 511];

    // CentreonACL access rights, see Centreon\Domain\Repository\TopologyRepository
    private const ACL_ACCESS_READ_WRITE = 1;
    private const ACL_ACCESS_READ_ONLY = 2;

    /** @var array{mixed, mixed}|null the variable as found in ENV and SERVER before useTemporaryMediaRoot() */
    private ?array $previousMediaRootVariable = null;

    private Connection $connection;

    /** @var list<string> uploaded files to remove after the test */
    private array $uploadedFiles = [];

    private function setUpImages(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->createMediaRoot();
        $this->previousMediaRootVariable = [$_ENV['CENTREON_TEST_MEDIA_ROOT'] ?? null, $_SERVER['CENTREON_TEST_MEDIA_ROOT'] ?? null];
        $_ENV['CENTREON_TEST_MEDIA_ROOT'] = $_SERVER['CENTREON_TEST_MEDIA_ROOT'] = (string) $this->mediaRoot;
    }

    private function tearDownImages(): void
    {
        if ($this->previousMediaRootVariable !== null) {
            [$previousEnv, $previousServer] = $this->previousMediaRootVariable;
            if ($previousEnv === null) {
                unset($_ENV['CENTREON_TEST_MEDIA_ROOT']);
            } else {
                $_ENV['CENTREON_TEST_MEDIA_ROOT'] = $previousEnv;
            }
            if ($previousServer === null) {
                unset($_SERVER['CENTREON_TEST_MEDIA_ROOT']);
            } else {
                $_SERVER['CENTREON_TEST_MEDIA_ROOT'] = $previousServer;
            }
            $this->previousMediaRootVariable = null;
        }

        foreach ($this->uploadedFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->uploadedFiles = [];
        $this->removeMediaRoot();
    }

    /**
     * Logs in a new non-admin user holding the images page with the given access right, and the given image folders.
     *
     * @param ?int $accessRight null for no page at all
     * @param list<int>|true $folderIds the image folders granted, true for all of them
     */
    private function loginAsImagesUser(?int $accessRight, array|bool $folderIds = []): void
    {
        $alias = 'img' . bin2hex(random_bytes(6));
        self::createApiUser($this->connection, $alias, admin: false);
        $contactId = $this->connection->fetchOne('SELECT contact_id FROM contact WHERE contact_alias = :alias', ['alias' => $alias]);
        Assert::integerish($contactId);

        $this->connection->insert('acl_groups', ['acl_group_name' => "group-{$alias}", 'acl_group_alias' => "group-{$alias}", 'acl_group_activate' => '1']);
        $accessGroupId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $accessGroupId, 'contact_contact_id' => (int) $contactId]);

        if ($accessRight !== null) {
            $this->connection->insert('acl_topology', ['acl_topo_name' => "topology-{$alias}", 'acl_topo_alias' => "topology-{$alias}", 'acl_topo_activate' => '1']);
            $aclTopologyId = (int) $this->connection->lastInsertId();
            $this->connection->insert('acl_group_topology_relations', ['acl_group_id' => $accessGroupId, 'acl_topology_id' => $aclTopologyId]);
            foreach (self::IMAGES_TOPOLOGY_PAGES as $topologyPage) {
                $topologyId = $this->connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = :page', ['page' => $topologyPage]);
                Assert::integerish($topologyId, "topology_page {$topologyPage} not found in fixtures");
                $this->connection->insert('acl_topology_relations', [
                    'topology_topology_id' => (int) $topologyId,
                    'acl_topo_id' => $aclTopologyId,
                    'access_right' => $accessRight,
                ]);
            }
        }

        $this->connection->insert('acl_resources', [
            'acl_res_name' => "resource-{$alias}",
            'acl_res_alias' => "resource-{$alias}",
            'acl_res_activate' => '1',
            'all_image_folders' => $folderIds === true ? '1' : '0',
        ]);
        $aclResourceId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_res_group_relations', ['acl_res_id' => $aclResourceId, 'acl_group_id' => $accessGroupId]);
        foreach (is_array($folderIds) ? $folderIds : [] as $folderId) {
            $this->connection->insert('acl_resources_image_folder_relations', ['acl_res_id' => $aclResourceId, 'dir_id' => $folderId]);
        }

        $this->login($alias);
    }

    /**
     * A folder row, and its directory unless told otherwise.
     */
    private function insertFolder(string $name, ?string $comment = null, bool $withDirectory = true, ?string $directory = null): int
    {
        $directory ??= $name;
        $this->connection->insert('view_img_dir', ['dir_name' => $name, 'dir_alias' => $directory, 'dir_comment' => $comment]);
        if ($withDirectory) {
            mkdir($this->mediaPath($directory), 0o775, true);
        }

        return (int) $this->connection->lastInsertId();
    }

    /**
     * An image row in the folder, and its file unless its content is null.
     */
    /**
     * @param ?string $imageName the name legacy stored beside the file name, its base name when null
     */
    private function insertImage(int $folderId, string $filename, ?string $content = '', ?string $comment = null, ?string $imageName = null): int
    {
        $this->connection->insert('view_img', [
            'img_name' => $imageName ?? pathinfo($filename, \PATHINFO_FILENAME),
            'img_path' => $filename,
            'img_comment' => $comment,
        ]);
        $imageId = (int) $this->connection->lastInsertId();
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $folderId, 'img_img_id' => $imageId]);

        if ($content !== null) {
            $directory = $this->connection->fetchOne('SELECT dir_alias FROM view_img_dir WHERE dir_id = ?', [$folderId]);
            Assert::string($directory);
            $this->writeMediaFile($directory, $filename, $content);
        }

        return $imageId;
    }

    /**
     * A file the test client sends as an upload, under the given client name.
     */
    private function uploadedFile(string $clientName, string $content, string $mimeType = 'application/octet-stream'): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'upload-');
        file_put_contents($path, $content);
        $this->uploadedFiles[] = $path;

        return new UploadedFile($path, $clientName, $mimeType, null, true);
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, UploadedFile> $files
     *
     * @return array{headers: array<string, string>, extra: array{parameters: array<string, string>, files: array<string, UploadedFile>}}
     */
    private static function multipart(array $fields, array $files = []): array
    {
        return [
            'headers' => ['Content-Type' => 'multipart/form-data', SameOriginRequestListener::HEADER => SameOriginRequestListener::HEADER_VALUE],
            'extra' => ['parameters' => $fields, 'files' => $files],
        ];
    }

    /**
     * @return array{img_name: string, img_path: string, img_comment: string|null, folder_id: int}|null
     */
    private function imageRow(int $imageId): ?array
    {
        /** @var array{img_name: string, img_path: string, img_comment: string|null, folder_id: int}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT img.img_name, img.img_path, img.img_comment, rel.dir_dir_parent_id AS folder_id
             FROM view_img img LEFT JOIN view_img_dir_relation rel ON rel.img_img_id = img.img_id
             WHERE img.img_id = ?',
            [$imageId],
        );

        return $row === false ? null : $row;
    }

    /**
     * @param list<mixed> $params
     */
    private function fetchString(string $sql, array $params = []): string
    {
        $value = $this->connection->fetchOne($sql, $params);
        Assert::nullOrScalar($value);

        return (string) $value;
    }

    private function errorCode(ResponseInterface $response): int
    {
        $code = $response->toArray(false)['code'] ?? null;
        Assert::integer($code);

        return $code;
    }

    private function errorMessage(ResponseInterface $response): string
    {
        $message = $response->toArray(false)['message'] ?? null;
        Assert::string($message);

        return $message;
    }

    /**
     * @return list<array<string, mixed>> the members of a listing
     */
    private function members(ResponseInterface $response): array
    {
        $members = $response->toArray()['member'] ?? null;
        Assert::isList($members);
        Assert::allIsArray($members);

        /** @var list<array<string, mixed>> $members */
        return $members;
    }

    /**
     * @param list<string> $directories
     *
     * @return list<string> the images registered in these directories, as "directory/file", sorted
     */
    private function registeredImages(array $directories): array
    {
        $images = $this->connection->fetchFirstColumn(
            "SELECT CONCAT(COALESCE(NULLIF(dir.dir_alias, ''), dir.dir_name), '/', img.img_path) AS image
             FROM view_img img
             INNER JOIN view_img_dir_relation rel ON rel.img_img_id = img.img_id
             INNER JOIN view_img_dir dir ON dir.dir_id = rel.dir_dir_parent_id
             WHERE COALESCE(NULLIF(dir.dir_alias, ''), dir.dir_name) IN (?)
             ORDER BY image",
            [$directories],
            [ArrayParameterType::STRING],
        );
        Assert::allString($images);

        return $images;
    }

    private function countImagesNamed(string $filename): int
    {
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM view_img WHERE img_path = ?', [$filename]);
        Assert::integerish($count);

        return (int) $count;
    }
}
