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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\State\EngineStatistics;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\MonitoringConfiguration\Domain\Exception\PollerNotFoundException;
use App\PlatformStatus\Domain\Model\EngineStatistics\EngineChart;
use App\PlatformStatus\Domain\Model\EngineStatistics\EngineSeries;
use App\PlatformStatus\Domain\Model\EngineStatistics\StatisticsPeriod;
use App\PlatformStatus\Domain\Service\EngineStatisticsReaderInterface;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\EngineStatistics\EngineChartOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\EngineStatistics\EngineSeriesOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\EngineStatistics\EngineStatisticsResource;
use App\PlatformStatus\Infrastructure\ApiPlatform\State\VisiblePollers;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Webmozart\Assert\Assert;

/**
 * @implements ProviderInterface<EngineStatisticsResource>
 */
final readonly class GetEngineStatisticsProvider implements ProviderInterface
{
    public function __construct(
        private VisiblePollers $visiblePollers,
        private EngineStatisticsReaderInterface $reader,
    ) {
    }

    /**
     * @throws PollerNotFoundException when the poller does not exist, is disabled, or is not one the user may see
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): EngineStatisticsResource
    {
        Assert::integer($uriVariables['pollerId']);
        $poller = $this->visiblePollers->get($uriVariables['pollerId']);
        $statistics = $this->reader->read($poller->id(), $this->getPeriod($operation));

        return new EngineStatisticsResource(
            pollerId: $poller->id()->value,
            pollerName: $poller->name->value,
            times: $statistics->times,
            charts: array_values(array_map(
                static fn (EngineChart $chart): EngineChartOutput => new EngineChartOutput($chart->name, array_values(array_map(
                    static fn (EngineSeries $series): EngineSeriesOutput => new EngineSeriesOutput($series->metric, $series->values),
                    iterator_to_array($chart->series),
                ))),
                iterator_to_array($statistics->charts),
            )),
        );
    }

    private function getPeriod(Operation $operation): StatisticsPeriod
    {
        $start = $operation->getParameters()?->get('start')?->getValue();
        $end = $operation->getParameters()?->get('end')?->getValue();
        Assert::string($start);
        Assert::string($end);

        try {
            return new StatisticsPeriod(new \DateTimeImmutable($start), new \DateTimeImmutable($end));
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException('The "end" must be after the "start".', $exception);
        }
    }
}
