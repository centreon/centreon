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
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveColorModeEnum;
use App\MonitoringConfiguration\Domain\Security\GraphCurvePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Service\ServiceChoicesOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve\CreateGraphCurveProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve\DeleteGraphCurveProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve\GetGraphCurveProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve\ListGraphCurveMetricNamesProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve\ListGraphCurvesProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve\PatchGraphCurveProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Service\ListServicesChoicesProvider;

/**
 * A curve of Monitoring > Performances > Curves: how the graphs draw a metric. Readable with the menu access, read-only
 * or read-write; writable with the read-write access.
 */
#[ApiResource(
    shortName: 'GraphCurve',
    operations: [
        new GetCollection(
            uriTemplate: '/configuration/graph_curves',
            provider: ListGraphCurvesProvider::class,
            openapi: new Model\Operation(
                summary: 'List graph curves',
                responses: [
                    400 => new Model\Response('Invalid filter, sort or pagination parameter'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list graph curves'),
                ],
                parameters: [
                    new Model\Parameter(
                        name: 'search',
                        in: 'query',
                        description: 'Plain text: keeps the curves whose name or metric name contains it',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'name[lk]',
                        in: 'query',
                        description: 'Keeps the curves whose name contains the value',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'metric_name[lk]',
                        in: 'query',
                        description: 'Keeps the curves whose metric name contains the value',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'sort',
                        in: 'query',
                        description: 'Sort by one or several fields, in order of precedence (e.g. `sort[name]=asc`). '
                            . 'Default: name ascending. Asc on `is_default` lists the default curve last.',
                        required: false,
                        style: 'deepObject',
                        explode: true,
                        schema: [
                            'type' => 'object',
                            'properties' => [
                                'name' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'metric_name' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'order' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'is_default' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                            ],
                        ],
                    ),
                ],
            ),
            security: '
                is_granted("' . GraphCurvePermissionEnum::CanRead->value . '") or
                is_granted("' . GraphCurvePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to list graph curves',
        ),
        // The curve form's selectors: no stability guarantee.
        new GetCollection(
            uriTemplate: '/configuration/graph_curves/metric_names',
            openapi: false,
            security: 'is_granted("' . GraphCurvePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to access metric names',
            output: GraphCurveMetricNameOutput::class,
            provider: ListGraphCurveMetricNamesProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/configuration/graph_curves/services',
            openapi: false,
            security: 'is_granted("' . GraphCurvePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to access services',
            itemUriTemplate: '/configuration/services/{id}',
            output: ServiceChoicesOutput::class,
            provider: ListServicesChoicesProvider::class,
        ),
        new Get(
            uriTemplate: '/configuration/graph_curves/{id}',
            // Positive integers only: the sibling selector routes keep matching their own providers.
            requirements: ['id' => '[1-9]\d*'],
            provider: GetGraphCurveProvider::class,
            openapi: new Model\Operation(
                summary: 'Get a graph curve',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to view graph curves'),
                    404 => new Model\Response('Graph curve not found'),
                ],
            ),
            security: '
                is_granted("' . GraphCurvePermissionEnum::CanRead->value . '") or
                is_granted("' . GraphCurvePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to view graph curves',
        ),
        new Post(
            uriTemplate: '/configuration/graph_curves',
            input: CreateGraphCurveInput::class,
            processor: CreateGraphCurveProcessor::class,
            openapi: new Model\Operation(
                summary: 'Create a graph curve',
                description: 'Only the name and the metric name are required. A curve made the default replaces the '
                    . 'current default, in the same change.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to create graph curves'),
                    409 => new Model\Response('A curve of the same scope already has this name or styles this metric'),
                    422 => new Model\Response('Invalid input, or a service that does not exist on the host or is not accessible'),
                ],
            ),
            security: 'is_granted("' . GraphCurvePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to create graph curves',
        ),
        new Patch(
            uriTemplate: '/configuration/graph_curves/{id}',
            requirements: ['id' => '[1-9]\d*'],
            // Write-only action: no item provider, the handler loads the curve itself and answers 404 when missing.
            read: false,
            input: PatchGraphCurveInput::class,
            processor: PatchGraphCurveProcessor::class,
            openapi: new Model\Operation(
                summary: 'Update a graph curve',
                description: 'Partially updates a curve: a key left out is left untouched, a key sent as null clears '
                    . 'the value when it can be cleared. Making a curve the default replaces the current default, in the '
                    . 'same change; the default curve cannot be unset by itself. The legend of the default curve is '
                    . 'always null. Returns the updated curve.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to update graph curves'),
                    404 => new Model\Response('Graph curve not found'),
                    409 => new Model\Response('A curve of the same scope already has this name or styles this metric'),
                    422 => new Model\Response('Invalid input: a service that does not exist on the host or is not '
                        . 'accessible, a manual colour mode without line colour, or the default curve unset'),
                ],
            ),
            security: 'is_granted("' . GraphCurvePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to update graph curves',
        ),
        new Delete(
            uriTemplate: '/configuration/graph_curves/{id}',
            requirements: ['id' => '[1-9]\d*'],
            read: false,
            processor: DeleteGraphCurveProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete a graph curve',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to delete graph curves'),
                    404 => new Model\Response('Graph curve not found'),
                    409 => new Model\Response('The default curve cannot be deleted'),
                ],
            ),
            security: 'is_granted("' . GraphCurvePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to delete graph curves',
        ),
    ],
)]
final class GraphCurveResource
{
    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        public int $id,

        public string $name,

        #[ApiProperty(description: 'The metric the curve styles, matched case-insensitively; "*" stands for any characters')]
        public string $metricName,

        #[ApiProperty(description: 'The service the curve is restricted to; null for a global curve, which applies to every service')]
        public ?GraphCurveServiceOutput $service,

        #[ApiProperty(description: 'Shown in place of the metric name; always null on the default curve')]
        public ?string $legend,

        public CurveColorModeEnum $colorMode,

        #[ApiProperty(description: 'Null only in random mode', openapiContext: ['example' => '#1E90FF'])]
        public ?string $lineColor,

        public bool $isFilled,

        public ?string $areaColor,

        #[ApiProperty(description: 'Transparency of the filled area, in percent: the area opacity is 1 - transparency / 100')]
        public int $transparency,

        #[ApiProperty(description: 'Drawn below the axis')]
        public bool $isInverted,

        public bool $isStacked,

        #[ApiProperty(description: 'Rank among the stacked curves')]
        public ?int $order,

        #[ApiProperty(description: 'The statistics the graph legend prints; the others read "N/A"')]
        public GraphCurveLegendValuesOutput $legendValues,

        #[ApiProperty(description: 'The minimum and maximum are printed as integers')]
        public bool $roundMinMax,

        #[ApiProperty(description: 'The curve styling every metric no other curve matches')]
        public bool $isDefault,

        public ?string $comment,
    ) {
    }
}
