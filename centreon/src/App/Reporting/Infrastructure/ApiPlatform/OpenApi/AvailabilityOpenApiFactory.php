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

namespace App\Reporting\Infrastructure\ApiPlatform\OpenApi;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\Tag;
use ApiPlatform\OpenApi\OpenApi;
use App\Reporting\Domain\Model\Availability\AvailabilityStatusEnum;
use App\Reporting\Domain\Model\Period\PeriodPresetEnum;
use App\Reporting\Domain\Model\Period\ReportingPeriod;
use App\Reporting\Domain\Repository\Criteria\AvailabilityMemberCriteria;
use App\Reporting\Infrastructure\ApiPlatform\State\Availability\ReportingRequestResolver;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;

/**
 * Documents the query parameters every availability report reads, the reporting period, and those of its member
 * listings, the name filter and the sort, as {@see ReportingRequestResolver} and the member listings read them.
 */
#[AsDecorator('api_platform.openapi.factory')]
final readonly class AvailabilityOpenApiFactory implements OpenApiFactoryInterface
{
    public const TAG = 'Availability reporting';
    private const PATH_PREFIX = '/reporting/availability/';
    private const MEMBER_LISTING_SUFFIXES = ['/hosts', '/services'];
    private const PATH_PARAMETERS = [
        'hostId' => 'The host',
        'serviceId' => 'The service, of the host',
        'hostGroupId' => 'The host group',
        'serviceGroupId' => 'The service group',
    ];

    public function __construct(
        private OpenApiFactoryInterface $decorated,
    ) {
    }

    public function __invoke(array $context = []): OpenApi
    {
        $openApi = ($this->decorated)($context);
        $paths = $openApi->getPaths();
        /** @var array<string, PathItem> $pathItems */
        $pathItems = $paths->getPaths();
        foreach ($pathItems as $path => $pathItem) {
            $operation = $pathItem->getGet();
            if ($operation === null) {
                continue;
            }
            if (! str_contains($path, self::PATH_PREFIX)) {
                continue;
            }
            if (! str_contains($path, '{')) {
                continue;
            }

            $parameters = [...$this->pathParameters($operation), ...$this->periodParameters()];
            if ($this->isMemberListing($path)) {
                $parameters = [...$parameters, ...$this->memberParameters($path)];
            }
            $paths->addPath($path, $pathItem->withGet($operation->withParameters($parameters)));
        }

        /** @var list<Tag> $tags */
        $tags = $openApi->getTags();

        return $openApi->withTags(array_map(
            static fn (Tag $tag): Tag => $tag->getName() === self::TAG
                ? $tag->withDescription(
                    'The availability of hosts, services, host groups and service groups over a reporting period, as '
                    . 'the reporting cron archives it: Reporting > Availability. A user reports on the resources of '
                    . 'their access only; a group counts the members they may see only.',
                )
                : $tag,
            $tags,
        ));
    }

    /**
     * @return list<Parameter>
     */
    private function pathParameters(Operation $operation): array
    {
        /** @var list<Parameter> $parameters */
        $parameters = $operation->getParameters() ?? [];

        return array_values(array_map(
            static fn (Parameter $parameter): Parameter => $parameter->getIn() === 'path'
                ? $parameter
                    ->withDescription(self::PATH_PARAMETERS[$parameter->getName()] ?? $parameter->getDescription())
                    ->withSchema(['type' => 'integer', 'minimum' => 1])
                : $parameter,
            $parameters,
        ));
    }

    /**
     * @return list<Parameter>
     */
    private function periodParameters(): array
    {
        $presets = array_map(static fn (PeriodPresetEnum $preset): string => $preset->value, PeriodPresetEnum::cases());

        return [
            new Parameter(
                name: ReportingRequestResolver::PERIOD,
                in: 'query',
                description: 'A predefined reporting period, ending at the start of today; "this_week", "this_month" '
                    . 'and "this_year" start on the first day of the week, month or year of yesterday. Not with '
                    . '"start" and "end". Defaults to "yesterday" when neither is given.',
                required: false,
                schema: ['type' => 'string', 'enum' => $presets],
            ),
            new Parameter(
                name: ReportingRequestResolver::START,
                in: 'query',
                description: 'The first day reported on, with "end". Days are counted in the time zone of the '
                    . 'platform, which the response names.',
                required: false,
                schema: ['type' => 'string', 'format' => 'date'],
            ),
            new Parameter(
                name: ReportingRequestResolver::END,
                in: 'query',
                description: sprintf(
                    'The last day reported on, included, with "start": yesterday at the latest, %d days after '
                    . '"start" at most.',
                    ReportingPeriod::MAX_DAYS - 1,
                ),
                required: false,
                schema: ['type' => 'string', 'format' => 'date'],
            ),
        ];
    }

    /**
     * @return list<Parameter>
     */
    private function memberParameters(string $path): array
    {
        $statuses = str_ends_with($path, '/hosts')
            ? ['up', 'down', 'unreachable']
            : ['ok', 'warning', 'critical', 'unknown'];
        $statuses = [...$statuses, AvailabilityStatusEnum::Downtime->value, AvailabilityStatusEnum::Undetermined->value];

        $fields = [AvailabilityMemberCriteria::SORT_NAME];
        if (str_ends_with($path, '/services')) {
            $fields[] = AvailabilityMemberCriteria::SORT_HOST_NAME;
        }
        $fields = [...$fields, AvailabilityMemberCriteria::SORT_AVAILABILITY, ...$statuses, AvailabilityMemberCriteria::SORT_TOTAL_ALERTS];

        $parameters = [
            new Parameter(
                name: 'name[lk]',
                in: 'query',
                description: 'Only the members whose name holds this text.',
                required: false,
                schema: ['type' => 'string'],
            ),
        ];
        foreach ($fields as $field) {
            $parameters[] = new Parameter(
                name: "sort[{$field}]",
                in: 'query',
                description: match (true) {
                    \in_array($field, $statuses, true) => "Sort on the time spent {$field}, which sorts as its percentage.",
                    $field === AvailabilityMemberCriteria::SORT_AVAILABILITY => 'Sort on the share of the known time spent up or OK, the members without known time last.',
                    default => "Sort on {$field}.",
                },
                required: false,
                schema: ['type' => 'string', 'enum' => ['asc', 'desc']],
            );
        }

        return $parameters;
    }

    private function isMemberListing(string $path): bool
    {
        foreach (self::MEMBER_LISTING_SUFFIXES as $suffix) {
            if (str_ends_with($path, $suffix) && ! str_ends_with($path, self::PATH_PREFIX . 'hosts')) {
                return true;
            }
        }

        return false;
    }
}
