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

namespace App\Security\Infrastructure\ApiPlatform\Resource\ActionAccess;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Security\Domain\Security\ActionAccessPermissionEnum;
use App\Security\Infrastructure\ApiPlatform\State\ActionAccess\DuplicateActionAccessesProcessor;

// A resource of its own: API Platform builds the IRI of the answered collection from the operation's resource, which
// must have no item identifier.
#[Post(
    shortName: 'DuplicateActionAccess',
    description: 'The outcome of one copy, or of one requested action access that could not be copied',
    uriTemplate: '/administration/action_accesses/_duplicate',
    input: DuplicateActionAccessesInput::class,
    processor: DuplicateActionAccessesProcessor::class,
    status: 200,
    openapi: new Model\Operation(
        tags: ['ActionAccess'],
        summary: 'Duplicate action accesses',
        description: 'Makes `nb_duplicates` copies of each action access. A copy keeps everything but the name of its '
            . 'original, and is named after it with the first free "_<n>" suffix.',
        responses: [
            200 => new Model\Response(
                description: 'One member per copy made and one per action access that could not be copied',
                content: new \ArrayObject([
                    'application/ld+json' => new Model\MediaType(schema: new \ArrayObject([
                        'type' => 'object',
                        'properties' => [
                            '@context' => ['type' => 'string'],
                            '@id' => ['type' => 'string'],
                            '@type' => ['type' => 'string', 'example' => 'Collection'],
                            'totalItems' => ['type' => 'integer'],
                            'member' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/DuplicateActionAccess.jsonld']],
                        ],
                    ])),
                    'application/json' => new Model\MediaType(schema: new \ArrayObject([
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/DuplicateActionAccess'],
                    ])),
                ]),
            ),
            401 => new Model\Response('Authentication required'),
            403 => new Model\Response('You are not allowed to duplicate action accesses'),
            422 => new Model\Response('Invalid input'),
        ],
    ),
    security: 'is_granted("' . ActionAccessPermissionEnum::CanReadAndWrite->value . '")',
    securityMessage: 'You are not allowed to duplicate action accesses',
)]
final readonly class DuplicateActionAccessResource
{
    public function __construct(
        #[ApiProperty(description: 'The copy, absent when the duplication failed')]
        public ?int $copyId,
        #[ApiProperty(description: '204 for a copy, 404 for an unknown action access, 422 when the name of a copy would be too long')]
        public int $status,
        public string $message,
        #[ApiProperty(description: 'The action access that could not be copied, absent for a copy')]
        public ?int $sourceId = null,
    ) {
    }
}
