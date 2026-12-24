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

namespace App\Upgrade\Infrastructure\ApiPlatform\Resource;

use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Upgrade\Infrastructure\ApiPlatform\State\UpdateProcessor;

#[Post(
    shortName: 'Upgrade',
    uriTemplate: '/platform/updates',
    processor: UpdateProcessor::class,
    status: 200,
    deserialize: false,
    errors: [],
    openapi: new Model\Operation(
        responses: [
            200 => new Model\Response(
                'The platform is updated, but some modules failed to update: retry them from the Extension Manager',
                new \ArrayObject([
                    'application/json' => ['schema' => [
                        'type' => 'object',
                        'properties' => [
                            'failed_modules' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'module' => ['type' => 'string'],
                                        'reason' => ['type' => 'string'],
                                    ],
                                ],
                            ],
                        ],
                    ]],
                ]),
            ),
            204 => new Model\Response('The platform and its modules are updated'),
            409 => new Model\Response('An update is already in progress'),
            500 => new Model\Response('The update failed'),
        ],
    ),
    security: "is_granted('ROLE_SUPER_ADMIN')",
    securityMessage: 'Only admin users can perform upgrades',
)]
final readonly class UpdateResource
{
    /**
     * @param list<array{module: string, reason: string}> $failedModules
     */
    public function __construct(
        public array $failedModules = [],
    ) {
    }
}
