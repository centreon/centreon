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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\MonitoringConfiguration\Domain\Security\GraphCurvePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve\DuplicateGraphCurvesProcessor;

/**
 * The outcome of one copy, or of one requested curve that could not be copied. A resource of its own, as for the
 * duplication of commands: API Platform builds the IRI of the answered collection from the operation's resource,
 * which must have no item identifier.
 */
#[Post(
    shortName: 'DuplicateGraphCurve',
    uriTemplate: '/configuration/graph_curves/_duplicate',
    input: DuplicateGraphCurvesInput::class,
    processor: DuplicateGraphCurvesProcessor::class,
    status: 200,
    openapi: new Model\Operation(
        tags: ['GraphCurve'],
        summary: 'Duplicate graph curves',
        description: 'Makes `nb_duplicates` copies of each curve. A copy keeps every setting of its original, '
            . 'its scope and metric included, is named after it with the first free "_<n>" suffix of that '
            . 'scope, and is never the default.',
        responses: [
            200 => new Model\Response(
                description: 'A collection holding one member per copy made and one per curve that could not be copied',
                content: new \ArrayObject([
                    'application/ld+json' => new Model\MediaType(
                        example: [
                            '@context' => '/centreon/api/contexts/DuplicateGraphCurve',
                            '@id' => '/centreon/api/.well-known/genid/b69ebebaa3bb3de34dd8',
                            '@type' => 'Collection',
                            'totalItems' => 2,
                            'member' => [
                                [
                                    '@id' => '/centreon/api/.well-known/genid/c2afa2366f6f99491863',
                                    '@type' => 'DuplicateGraphCurveResource',
                                    'graph_curve' => '/centreon/api/configuration/graph_curves/98',
                                    'status' => 204,
                                    'message' => 'Graph curve duplicated successfully',
                                ],
                                [
                                    '@id' => '/centreon/api/.well-known/genid/3fa305a034165257c384',
                                    '@type' => 'DuplicateGraphCurveResource',
                                    'status' => 404,
                                    'message' => 'Graph curve with ID 99 not found',
                                    'source_id' => 99,
                                ],
                            ],
                        ],
                    ),
                ]),
            ),
            401 => new Model\Response('Authentication required'),
            403 => new Model\Response('You are not allowed to duplicate graph curves'),
            422 => new Model\Response('Invalid input'),
        ],
    ),
    security: 'is_granted("' . GraphCurvePermissionEnum::CanReadAndWrite->value . '")',
    securityMessage: 'You are not allowed to duplicate graph curves',
)]
final readonly class DuplicateGraphCurveResource
{
    public function __construct(
        #[ApiProperty(description: 'IRI of the copy, absent when the duplication failed', readableLink: false)]
        public ?GraphCurveResource $graphCurve,

        #[ApiProperty(description: '204 for a copy, 404 for an unknown curve, 422 when the name of a copy would be too long')]
        public int $status,

        public string $message,

        #[ApiProperty(description: 'The curve that could not be copied, absent for a copy')]
        public ?int $sourceId = null,
    ) {
    }
}
