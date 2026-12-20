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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Security\HostPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\HostTemplatePermissionEnum;
use App\MonitoringConfiguration\Domain\Security\ImageActionEnum;
use App\MonitoringConfiguration\Domain\Security\ImagePermissionEnum;
use App\MonitoringConfiguration\Domain\Security\ServicePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\DeleteMediaProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\GetMediaImageProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\GetMediaStorageProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\ListMediaImagesProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\ListMediasChoicesProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\ListMediasProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\PatchMediaProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\SynchronizeMediaProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\UploadMediaInputProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\UploadMediaProcessor;
use App\Shared\Infrastructure\ApiPlatform\Routing\PlatformCondition;
use App\Shared\Infrastructure\ApiPlatform\SameOriginRequestListener;

#[ApiResource(
    shortName: 'Media',
    operations: [
        new GetCollection(
            uriTemplate: '/configuration/hosts/medias',
            openapi: false,
            security: 'is_granted("' . HostPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to access medias',
            itemUriTemplate: '/configuration/medias/{id}',
            output: MediaChoicesOutput::class,
            provider: ListMediasChoicesProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/configuration/services/medias',
            openapi: false,
            security: 'is_granted("' . ServicePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to access medias',
            itemUriTemplate: '/configuration/medias/{id}',
            output: MediaChoicesOutput::class,
            provider: ListMediasChoicesProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/configuration/host_templates/medias',
            openapi: false,
            security: 'is_granted("' . HostTemplatePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to access medias',
            itemUriTemplate: '/configuration/medias/{id}',
            output: MediaChoicesOutput::class,
            provider: ListMediasChoicesProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/configuration/medias',
            provider: ListMediasProvider::class,
            itemUriTemplate: '/configuration/medias/{id}',
            openapi: new Model\Operation(
                parameters: [
                    new Model\Parameter(
                        name: 'name[lk]',
                        in: 'query',
                        description: 'Filter by media name using "like" operator',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                ],
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            securityMessage: 'You must be authenticated to list medias',
        ),
        // temporary, to make itemUriTemplate work
        new NotExposed(uriTemplate: '/configuration/medias/{id}'),

        // The Administration > Images page. Only the images of the user's image folders are listed, never the
        // ones of the system folders (centreon-map, dashboards, ppm).
        new GetCollection(
            uriTemplate: '/administration/images',
            provider: ListMediaImagesProvider::class,
            output: MediaImageOutput::class,
            itemUriTemplate: '/administration/images/{id}',
            openapi: new Model\Operation(
                summary: 'List the images',
                description: 'Only the images of the folders the user may access are listed, never the ones of the system folders. Default sort: by folder, then by name. The size and modification time are read from the file, and are absent when the file is missing. An image that legacy stored in a folder whose directory no folder may have now (such as "cisco.v2"), or under a name with surrounding spaces, is not listed: no file operation could be offered on it. It stays as it is, and what references it keeps its image.',
                responses: [
                    400 => new Model\Response('Invalid filter, sort or pagination parameter'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list images'),
                ],
                parameters: [
                    new Model\Parameter('search', 'query', 'Plain text: keeps the images whose file name or folder name contains it', schema: ['type' => 'string']),
                    new Model\Parameter('folder_id', 'query', 'Keeps the images of this folder', schema: ['type' => 'integer', 'minimum' => 1]),
                    new Model\Parameter('sort[name]', 'query', 'Sort by file name', schema: ['type' => 'string', 'enum' => ['asc', 'desc']]),
                    new Model\Parameter('sort[folder]', 'query', 'Sort by folder name', schema: ['type' => 'string', 'enum' => ['asc', 'desc']]),
                ],
            ),
            security: '
                is_granted("' . ImagePermissionEnum::CanRead->value . '") or
                is_granted("' . ImagePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to list images',
        ),
        new Get(
            uriTemplate: '/administration/images/storage',
            // the disk is the platform's concern on Cloud
            condition: PlatformCondition::ON_PREMISE_ONLY,
            provider: GetMediaStorageProvider::class,
            output: MediaStorageOutput::class,
            openapi: new Model\Operation(
                summary: 'Get the free space of the disk holding the images',
                description: 'On-premise only.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to upload images'),
                ],
            ),
            security: 'is_granted("' . ImagePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to upload images',
        ),
        new Get(
            uriTemplate: '/administration/images/{id}',
            requirements: ['id' => '[1-9]\d*'],
            provider: GetMediaImageProvider::class,
            output: MediaImageOutput::class,
            openapi: new Model\Operation(
                summary: 'Get an image',
                description: 'With what references it, per kind.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to view images'),
                    404 => new Model\Response('Image not found'),
                ],
            ),
            security: '
                is_granted("' . ImagePermissionEnum::CanRead->value . '") or
                is_granted("' . ImagePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to view images',
        ),
        new Post(
            uriTemplate: '/administration/images',
            status: 201,
            // A multipart body: the provider reads the form, then it is validated like any input.
            read: true,
            deserialize: false,
            input: UploadMediaInput::class,
            output: MediaImageOutput::class,
            provider: UploadMediaInputProvider::class,
            processor: UploadMediaProcessor::class,
            extraProperties: [SameOriginRequestListener::EXTRA_PROPERTY => true],
            openapi: new Model\Operation(
                parameters: [
                    new Model\Parameter(SameOriginRequestListener::HEADER, 'header', 'Must be "' . SameOriginRequestListener::HEADER_VALUE . '": a request without it is refused (403), as a cross-site form cannot set it', required: true, schema: ['type' => 'string', 'enum' => [SameOriginRequestListener::HEADER_VALUE]]),
                ],
                summary: 'Upload an image',
                description: 'One file per request. The image is named after the file: every character of its name that is not a letter, a digit, "_" or "-" becomes "_", and its extension, lower-cased, must be png, jpg, jpeg, gif or svg. The content must match the extension, a raster image must decode, and an SVG image is stored rid of scripts, event handlers and external references. Files of at most ' . Media::MAX_FILE_SIZE . ' bytes. An image of the same name in the folder is a conflict, unless "overwrite" is true: its file is then replaced and it keeps its id, so what references it keeps its image.',
                requestBody: new Model\RequestBody(
                    content: new \ArrayObject([
                        'multipart/form-data' => [
                            'schema' => [
                                'type' => 'object',
                                'required' => ['file'],
                                'properties' => [
                                    'file' => ['type' => 'string', 'format' => 'binary'],
                                    'folder_id' => ['type' => 'integer', 'description' => 'An existing folder; either this or "folder_name"'],
                                    'folder_name' => ['type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]+$', 'description' => 'A folder to use, created when missing; needs access to all image folders. Either this or "folder_id"'],
                                    'comment' => ['type' => 'string'],
                                    'overwrite' => ['type' => 'boolean', 'default' => false],
                                ],
                            ],
                        ],
                    ]),
                    required: true,
                ),
                responses: [
                    201 => new Model\Response('Image stored, or replaced when "overwrite" is true'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to upload images, or to create folders, or the X-Requested-With header is missing'),
                    409 => new Model\Response('Code 40901: the folder already holds an image of that name; send it again with "overwrite" to replace it. Code 40902: "folder_name" names a folder that cannot be used, such as a legacy folder whose directory has a name no folder may have now. Code 40906: the directory of the folder is a link that leads to no reachable directory'),
                    415 => new Model\Response('The body is not sent as multipart/form-data'),
                    422 => new Model\Response('Invalid input: missing, oversized or invalid file, unknown or inaccessible folder'),
                ],
            ),
            security: 'is_granted("' . ImagePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to upload images',
            securityPostValidation: 'is_granted("' . ImageActionEnum::Upload->value . '", object)',
            securityPostValidationMessage: 'You are not allowed to create image folders',
        ),
        new Post(
            uriTemplate: '/administration/images/synchronization',
            status: 200,
            read: false,
            deserialize: false,
            validate: false,
            input: false,
            output: MediaSynchronizationOutput::class,
            processor: SynchronizeMediaProcessor::class,
            extraProperties: [SameOriginRequestListener::EXTRA_PROPERTY => true],
            openapi: new Model\Operation(
                parameters: [
                    new Model\Parameter(SameOriginRequestListener::HEADER, 'header', 'Must be "' . SameOriginRequestListener::HEADER_VALUE . '": a request without it is refused (403), as a cross-site form cannot set it', required: true, schema: ['type' => 'string', 'enum' => [SameOriginRequestListener::HEADER_VALUE]]),
                ],
                summary: 'Synchronize the images with the disk',
                description: 'Registers the folders and the images found on disk, system folders included, and forgets the images whose file is gone. A file is registered only when an upload would accept it; any other one is left on disk and reported as skipped, with its reason.',
                requestBody: new Model\RequestBody(content: new \ArrayObject()),
                responses: [
                    200 => new Model\Response('What the synchronization changed'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to synchronize images, or the X-Requested-With header is missing'),
                    503 => new Model\Response('The images directory is missing, unreadable or holds no folder: nothing was synchronized'),
                ],
            ),
            security: 'is_granted("' . ImageActionEnum::ManageFolders->value . '")',
            securityMessage: 'You are not allowed to synchronize images',
        ),
        new Patch(
            uriTemplate: '/administration/images/{id}',
            requirements: ['id' => '[1-9]\d*'],
            status: 204,
            // the handler loads the image itself, and answers 404 when it is missing or out of the user's folders
            read: false,
            input: PatchMediaInput::class,
            output: false,
            processor: PatchMediaProcessor::class,
            openapi: new Model\Operation(
                summary: 'Rename, move or comment an image',
                description: 'A key left out is left untouched. The image keeps its id, so what references it keeps its image; its file is renamed or moved on disk.',
                responses: [
                    204 => new Model\Response('Image updated'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to update images'),
                    404 => new Model\Response('Image not found'),
                    409 => new Model\Response('Code 40901: the target folder already holds an image of that name. Code 40903: the image is stored under a name holding a path, it can only be commented or deleted. Code 40905: the file of the image is missing from disk. Code 40906: the directory of the target folder is a link that leads to no reachable directory. Code 40909: another request moved the image meanwhile, reload and try again. Code 40910: the image is linked to several folders, so it cannot be renamed, nor moved into another of its folders'),
                    415 => new Model\Response('The body is not sent as application/merge-patch+json'),
                    422 => new Model\Response('Invalid input'),
                ],
            ),
            security: 'is_granted("' . ImagePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to update images',
        ),
        new Delete(
            uriTemplate: '/administration/images/{id}',
            requirements: ['id' => '[1-9]\d*'],
            status: 204,
            read: false,
            output: false,
            processor: DeleteMediaProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete an image',
                description: 'Its file is deleted. What referenced it is left without image.',
                responses: [
                    204 => new Model\Response('Image deleted'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to delete images'),
                    404 => new Model\Response('Image not found'),
                    409 => new Model\Response('Code 40909: another request moved the image meanwhile, reload and try again'),
                ],
            ),
            security: 'is_granted("' . ImagePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to delete images',
        ),
    ],
)]
final class MediaResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,

        public string $name,

        public string $url,
    ) {
    }
}
