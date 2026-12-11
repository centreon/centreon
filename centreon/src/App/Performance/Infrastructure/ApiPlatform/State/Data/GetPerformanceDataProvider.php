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

namespace App\Performance\Infrastructure\ApiPlatform\State\Data;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use ApiPlatform\Validator\ValidatorInterface;
use App\Performance\Domain\Model\MetricChart;
use App\Performance\Domain\Model\MetricSeries;
use App\Performance\Domain\Model\Sampling;
use App\Performance\Domain\Model\SamplingAggregationEnum;
use App\Performance\Domain\Model\SamplingIntervalEnum;
use App\Performance\Domain\Repository\MetricSeriesReader;
use App\Performance\Infrastructure\ApiPlatform\Resource\Data\PerformanceDataMetricOutput;
use App\Performance\Infrastructure\ApiPlatform\Resource\Data\PerformanceDataResource;
use App\Performance\Infrastructure\ApiPlatform\Resource\Data\PerformanceDataSourceOutput;
use App\Performance\Infrastructure\ApiPlatform\State\QueryTimeWindow;
use App\Performance\Infrastructure\ApiPlatform\State\VisibleMetrics;
use App\Security\Infrastructure\Security\CredentialUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Webmozart\Assert\Assert;

/**
 * Serves the series of the metrics asked for: validates the query string, looks every metric up again among those
 * the user may see (see VisibleMetrics), reads their values, then resamples them as asked. Only scoped metrics
 * reach the reader, since the legacy code behind it loads a metric by its id alone.
 *
 * @implements ProviderInterface<PerformanceDataResource>
 */
final readonly class GetPerformanceDataProvider implements ProviderInterface
{
    public function __construct(
        private VisibleMetrics $visibleMetrics,
        private MetricSeriesReader $reader,
        private ValidatorInterface $validator,
        private Security $security,
        private RequestStack $requestStack,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PerformanceDataResource
    {
        $request = $context['request'] ?? $this->requestStack->getCurrentRequest();
        Assert::isInstanceOf($request, Request::class);
        $parameters = $request->query->all();

        $query = new PerformanceDataQuery(
            metricId: $this->listOrValue($parameters['metric_id'] ?? null),
            start: $parameters['start'] ?? null,
            end: $parameters['end'] ?? null,
            interval: $parameters['interval'] ?? null,
            aggregation: $parameters['aggregation'] ?? null,
            timezone: $parameters['timezone'] ?? null,
        );
        $this->validator->validate($query);

        // Guaranteed by the constraints of the query.
        Assert::isList($query->metricId);
        Assert::allString($query->metricId);
        Assert::string($query->start);
        Assert::string($query->end);
        Assert::nullOrString($query->interval);
        Assert::nullOrString($query->aggregation);
        Assert::nullOrString($query->timezone);

        $window = QueryTimeWindow::fromQuery($query->start, $query->end);
        $metricIds = array_values(array_unique(array_map(intval(...), $query->metricId)));
        Assert::notEmpty($metricIds);

        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);
        $actor = $credentialUser->credential->actingUser();

        $metrics = $this->visibleMetrics->require($actor, $metricIds, 'metricId');

        $sampling = new Sampling(
            SamplingIntervalEnum::from($query->interval ?? SamplingIntervalEnum::Auto->value),
            SamplingAggregationEnum::from($query->aggregation ?? SamplingAggregationEnum::Average->value),
            new \DateTimeZone($query->timezone ?? 'UTC'),
        );
        $chart = $this->reader->read($actor, $metrics, $window);

        // the step is worked out from the chart as read, which tells whether it was resampled at all
        return $this->transform($sampling->resample($chart), $sampling->stepAfterResampling($chart), $metricIds);
    }

    /**
     * @param list<int> $requestedOrder
     */
    private function transform(MetricChart $chart, ?int $step, array $requestedOrder): PerformanceDataResource
    {
        $position = array_flip($requestedOrder);
        $series = $chart->series;
        // The series come in the order the user picked the metrics, whatever order rrdtool returned them in.
        usort(
            $series,
            static fn (MetricSeries $first, MetricSeries $second): int => $position[$first->metric->id] <=> $position[$second->metric->id],
        );

        return new PerformanceDataResource(
            base: $chart->base,
            step: $step,
            times: array_map(
                static fn (int $time): string => (new \DateTimeImmutable('@' . $time))->format(\DateTimeInterface::ATOM),
                $chart->times,
            ),
            metrics: array_map($this->transformSeries(...), $series),
        );
    }

    private function transformSeries(MetricSeries $series): PerformanceDataMetricOutput
    {
        $metric = $series->metric;
        $style = $series->style;

        return new PerformanceDataMetricOutput(
            metricId: $metric->id,
            metric: $metric->name,
            legend: $style->legend ?? $metric->name,
            unit: $metric->unit,
            hostId: $metric->service->hostId,
            hostName: $metric->service->hostName,
            serviceId: $metric->service->serviceId,
            serviceName: $metric->service->name,
            dsData: new PerformanceDataSourceOutput(
                dsColorLine: $style->lineColor,
                dsColorArea: $style->areaColor,
                dsFilled: $style->filled,
                dsInvert: $style->inverted,
                dsStack: $style->stacked,
                dsOrder: $style->order,
                dsTransparency: $style->transparency,
                dsLegend: $style->legend,
            ),
            data: $series->values,
            minimumValue: $series->minimum,
            maximumValue: $series->maximum,
            averageValue: $series->average,
            lastValue: $series->last,
            warningHighThreshold: $series->warningHigh,
            warningLowThreshold: $series->warningLow,
            criticalHighThreshold: $series->criticalHigh,
            criticalLowThreshold: $series->criticalLow,
        );
    }

    /**
     * "x[3]=1" arrives as an array with keys of its own: only its values matter, so a keyed list counts as a list.
     */
    private function listOrValue(mixed $value): mixed
    {
        return is_array($value) ? array_values($value) : $value;
    }
}
