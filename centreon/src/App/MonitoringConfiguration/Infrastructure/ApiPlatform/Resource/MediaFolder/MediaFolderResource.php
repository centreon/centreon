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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\MediaFolder;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\MonitoringConfiguration\Domain\Security\ImageActionEnum;
use App\MonitoringConfiguration\Domain\Security\ImagePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\MediaFolder\CreateMediaFolderProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\MediaFolder\DeleteMediaFolderProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\MediaFolder\GetMediaFolderProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\MediaFolder\ListMediaFoldersProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\MediaFolder\PatchMediaFolderProcessor;

/**
 * The image folders of the Administration > Images page. Listing them comes with the images menu; creating,
 * renaming and deleting them also needs access to all image folders. The system folders (centreon-map,
 * dashboards, ppm) are never listed, renamed nor deleted.
 */
#[ApiResource(
    shortName: 'MediaFolder',
    operations: [
        new GetCollection(
            uriTemplate: '/administration/images/folders',
            provider: ListMediaFoldersProvider::class,
            itemUriTemplate: '/administration/images/folders/{id}',
            openapi: new Model\Operation(
                summary: 'List the image folders',
                description: 'Only the folders the user may access are listed, never the system folders. Sorted by name. A folder that legacy gave a directory no folder may have now (such as "cisco.v2") is not listed; it stays as it is, and the images it holds keep serving what references them.',
                responses: [
                    400 => new Model\Response('Invalid filter or pagination parameter'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list image folders'),
                ],
                parameters: [
                    new Model\Parameter('search', 'query', 'Plain text: keeps the folders whose name contains it', schema: ['type' => 'string']),
                ],
            ),
            security: '
                is_granted("' . ImagePermissionEnum::CanRead->value . '") or
                is_granted("' . ImagePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to list image folders',
        ),
        new Get(
            uriTemplate: '/administration/images/folders/{id}',
            requirements: ['id' => '[1-9]\d*'],
            provider: GetMediaFolderProvider::class,
            openapi: new Model\Operation(
                summary: 'Get an image folder',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to view image folders'),
                    404 => new Model\Response('Image folder not found'),
                ],
            ),
            security: '
                is_granted("' . ImagePermissionEnum::CanRead->value . '") or
                is_granted("' . ImagePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to view image folders',
        ),
        new Post(
            uriTemplate: '/administration/images/folders',
            status: 201,
            input: CreateMediaFolderInput::class,
            processor: CreateMediaFolderProcessor::class,
            openapi: new Model\Operation(
                summary: 'Create an empty image folder',
                description: 'Its directory is created on disk. A folder whose name differs only by case is a conflict; a directory of that name found on disk without a folder is an invalid name: a synchronization registers it.',
                responses: [
                    201 => new Model\Response('Folder created'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to manage image folders'),
                    409 => new Model\Response('Code 40902: a folder of that name exists'),
                    422 => new Model\Response('Invalid input, or a directory of that name exists on disk without a folder'),
                ],
            ),
            security: 'is_granted("' . ImageActionEnum::ManageFolders->value . '")',
            securityMessage: 'You are not allowed to manage image folders',
        ),
        new Patch(
            uriTemplate: '/administration/images/folders/{id}',
            requirements: ['id' => '[1-9]\d*'],
            status: 204,
            read: false,
            input: PatchMediaFolderInput::class,
            output: false,
            processor: PatchMediaFolderProcessor::class,
            openapi: new Model\Operation(
                summary: 'Rename or comment an image folder',
                description: 'A key left out is left untouched. Renaming renames its directory on disk; the images keep their ids.',
                responses: [
                    204 => new Model\Response('Folder updated'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to manage image folders'),
                    404 => new Model\Response('Image folder not found'),
                    409 => new Model\Response('Code 40902: a folder of that name exists. Code 40904: another folder keeps its files in the same directory. Code 40906: the directory of the folder is missing from disk, cannot be read, or is a link: the message tells which'),
                    415 => new Model\Response('The body is not sent as application/merge-patch+json'),
                    422 => new Model\Response('Invalid input, or a directory of that name exists on disk without a folder'),
                ],
            ),
            security: 'is_granted("' . ImageActionEnum::ManageFolders->value . '")',
            securityMessage: 'You are not allowed to manage image folders',
        ),
        new Delete(
            uriTemplate: '/administration/images/folders/{id}',
            requirements: ['id' => '[1-9]\d*'],
            status: 204,
            read: false,
            output: false,
            processor: DeleteMediaFolderProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete an image folder with its images',
                description: 'Its directory and files are deleted. What referenced its images is left without image.',
                responses: [
                    204 => new Model\Response('Folder deleted'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to manage image folders'),
                    404 => new Model\Response('Image folder not found'),
                    409 => new Model\Response('Code 40904: another folder keeps its files in the same directory'),
                ],
            ),
            security: 'is_granted("' . ImageActionEnum::ManageFolders->value . '")',
            securityMessage: 'You are not allowed to manage image folders',
        ),
    ],
)]
final class MediaFolderResource
{
    /**
     * @param string $name render it as plain text
     * @param ?string $comment render it as plain text, never as HTML
     * @param int $imageCount the images it holds
     * @param int $usedBy how many objects reference its images
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        public ?string $comment,
        public int $imageCount,
        public int $usedBy,
    ) {
    }
}
