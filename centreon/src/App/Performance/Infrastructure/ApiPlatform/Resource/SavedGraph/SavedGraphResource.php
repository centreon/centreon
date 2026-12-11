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

namespace App\Performance\Infrastructure\ApiPlatform\Resource\SavedGraph;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Performance\Domain\Model\SavedGraph;
use App\Performance\Domain\Repository\Criteria\MetricCatalogCriteria;
use App\Performance\Domain\Security\PerformanceGraphPermissionEnum;
use App\Performance\Infrastructure\ApiPlatform\State\SavedGraph\CreateSavedGraphProcessor;
use App\Performance\Infrastructure\ApiPlatform\State\SavedGraph\DeleteSavedGraphProcessor;
use App\Performance\Infrastructure\ApiPlatform\State\SavedGraph\FindSavedGraphProvider;
use App\Performance\Infrastructure\ApiPlatform\State\SavedGraph\ListSavedGraphsProvider;
use App\Performance\Infrastructure\ApiPlatform\State\SavedGraph\UpdateSavedGraphProcessor;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A graph the logged-in user saved. Every operation only ever sees the user's own graphs: the id of someone
 * else's graph answers 404, as an unknown id does.
 */
#[ApiResource(
    shortName: 'PerformanceSavedGraph',
    operations: [
        new GetCollection(
            uriTemplate: '/monitoring/performance/saved_graphs',
            paginationEnabled: false,
            openapi: new Model\Operation(
                summary: 'List my saved graphs',
                description: 'Ordered by name. A user keeps at most ' . SavedGraph::MAX_PER_OWNER . ' saved graphs.',
                responses: [403 => new Model\Response('Not allowed to see performance graphs')],
            ),
            security: self::SECURITY,
            securityMessage: self::SECURITY_MESSAGE,
            provider: ListSavedGraphsProvider::class,
        ),
        new Get(
            uriTemplate: '/monitoring/performance/saved_graphs/{id}',
            openapi: new Model\Operation(
                summary: 'Get one of my saved graphs',
                responses: [
                    403 => new Model\Response('Not allowed to see performance graphs'),
                    404 => new Model\Response('No such saved graph among mine'),
                ],
            ),
            security: self::SECURITY,
            securityMessage: self::SECURITY_MESSAGE,
            provider: FindSavedGraphProvider::class,
        ),
        new Post(
            uriTemplate: '/monitoring/performance/saved_graphs',
            openapi: new Model\Operation(
                summary: 'Save a graph',
                description: 'Every metric must be one the user may see.',
                responses: [
                    403 => new Model\Response('Not allowed to see performance graphs'),
                    409 => new Model\Response('Name already used by one of my graphs'),
                    422 => new Model\Response('Invalid graph, or too many saved graphs (at most 200): delete one first'),
                ],
            ),
            security: self::SECURITY,
            securityMessage: self::SECURITY_MESSAGE,
            processor: CreateSavedGraphProcessor::class,
        ),
        new Patch(
            uriTemplate: '/monitoring/performance/saved_graphs/{id}',
            openapi: new Model\Operation(
                summary: 'Change one of my saved graphs',
                responses: [
                    403 => new Model\Response('Not allowed to see performance graphs'),
                    404 => new Model\Response('No such saved graph among mine'),
                    409 => new Model\Response('Name already used by another of my graphs'),
                    422 => new Model\Response('Invalid graph'),
                ],
            ),
            security: self::SECURITY,
            securityMessage: self::SECURITY_MESSAGE,
            provider: FindSavedGraphProvider::class,
            processor: UpdateSavedGraphProcessor::class,
        ),
        new Delete(
            uriTemplate: '/monitoring/performance/saved_graphs/{id}',
            openapi: new Model\Operation(
                summary: 'Delete one of my saved graphs',
                responses: [
                    403 => new Model\Response('Not allowed to see performance graphs'),
                    404 => new Model\Response('No such saved graph among mine'),
                ],
            ),
            security: self::SECURITY,
            securityMessage: self::SECURITY_MESSAGE,
            // the processor deletes by id and owner: a graph that cannot be read is still deleted
            read: false,
            processor: DeleteSavedGraphProcessor::class,
        ),
    ],
)]
final class SavedGraphResource
{
    private const SECURITY = 'is_granted("' . PerformanceGraphPermissionEnum::CanRead->value . '")';
    private const SECURITY_MESSAGE = 'You are not allowed to see performance graphs';

    /**
     * @param list<int> $metricIds
     */
    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        public ?int $id = null,

        #[ApiProperty(description: 'Unique among the graphs of the user', openapiContext: ['example' => 'Web front latency'])]
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: SavedGraph::MAX_NAME_LENGTH)]
        public string $name = '',

        #[ApiProperty(
            description: 'The metrics drawn, in drawing order: ids of /monitoring/performance/metrics',
            openapiContext: ['example' => [1201, 1202]],
        )]
        #[Assert\Count(min: 1, max: MetricCatalogCriteria::MAX_IDS_PER_FILTER)]
        #[Assert\Unique]
        #[Assert\All([new Assert\Type('integer'), new Assert\Positive()])]
        public array $metricIds = [],

        #[ApiProperty(
            description: 'The relative period shown, as the page names it; null, with no "custom_period", shows the '
                . 'default period',
            openapiContext: ['example' => 'last_24_h'],
        )]
        #[Assert\Regex(pattern: SavedGraph::TIME_PERIOD_PATTERN)]
        public ?string $timePeriod = null,

        // customPeriod and display are embedded as plain objects: without genId false, JSON-LD would give them a
        // generated @id
        #[ApiProperty(
            description: 'The fixed range of dates shown, for a graph saved on a custom or zoomed period. '
                . 'Either this or "time_period", not both: on a change, the one sent last replaces the other.',
            genId: false,
        )]
        #[Assert\Valid]
        public ?SavedGraphCustomPeriod $customPeriod = null,

        #[ApiProperty(
            description: 'How the graph is drawn: sampling, the way of the whole chart, and the metrics drawn another way. '
                . 'Every metric of "series" must be one of "metric_ids". Null draws it the default way.',
            genId: false,
        )]
        #[Assert\Valid]
        public ?SavedGraphDisplay $display = null,

        #[ApiProperty(writable: false)]
        public ?\DateTimeImmutable $createdAt = null,

        #[ApiProperty(writable: false)]
        public ?\DateTimeImmutable $updatedAt = null,
    ) {
    }

    public static function fromModel(SavedGraph $graph): self
    {
        return new self(
            id: $graph->id,
            name: $graph->name,
            metricIds: $graph->metricIds,
            timePeriod: $graph->timePeriod,
            customPeriod: SavedGraphCustomPeriod::fromModel($graph->customPeriod),
            display: SavedGraphDisplay::fromModel($graph->display),
            createdAt: $graph->createdAt,
            updatedAt: $graph->updatedAt,
        );
    }
}
