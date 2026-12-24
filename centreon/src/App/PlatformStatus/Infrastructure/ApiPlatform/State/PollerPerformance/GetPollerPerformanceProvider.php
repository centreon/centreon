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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\State\PollerPerformance;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\Poller;
use App\PlatformStatus\Domain\Exception\BrokerStatisticsUnavailableException;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerStatistics;
use App\PlatformStatus\Domain\Model\BrokerStatistics\StatisticsFailureEnum;
use App\PlatformStatus\Domain\Model\PollerPerformance\EngineActivity;
use App\PlatformStatus\Domain\Model\PollerPerformance\MapLink;
use App\PlatformStatus\Domain\Model\PollerPerformance\MapNode;
use App\PlatformStatus\Domain\Model\PollerPerformance\MapNodeFailureEnum;
use App\PlatformStatus\Domain\Repository\ConfiguredBrokerRepository;
use App\PlatformStatus\Domain\Repository\EngineActivityRepository;
use App\PlatformStatus\Domain\Repository\MonitoredBrokerRepository;
use App\PlatformStatus\Domain\Service\BrokerMapBuilder;
use App\PlatformStatus\Domain\Service\BrokerStatisticsReaderInterface;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\PollerPerformance\MapLinkOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\PollerPerformance\MapNodeOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\PollerPerformance\PollerActivityOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\PollerPerformance\PollerPerformanceResource;
use App\PlatformStatus\Infrastructure\ApiPlatform\State\BrokerStatistics\PublishedBroker;
use App\PlatformStatus\Infrastructure\ApiPlatform\State\VisiblePollers;
use App\Shared\Domain\Collection;
use Psr\Clock\ClockInterface;

/**
 * @implements ProviderInterface<PollerPerformanceResource>
 */
final readonly class GetPollerPerformanceProvider implements ProviderInterface
{
    public function __construct(
        private VisiblePollers $visiblePollers,
        private EngineActivityRepository $activityRepository,
        private ConfiguredBrokerRepository $configuredBrokerRepository,
        private MonitoredBrokerRepository $monitoredBrokerRepository,
        private BrokerStatisticsReaderInterface $reader,
        private BrokerMapBuilder $mapBuilder,
        private ClockInterface $clock,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PollerPerformanceResource
    {
        $pollers = $this->visiblePollers->findAll();
        $activities = $this->activityRepository->findByPollers($pollers)->toArray();
        $pollerIds = [];
        $addresses = [];
        $centralId = null;
        foreach ($pollers as $poller) {
            $pollerIds[] = $poller->id();
            $addresses[$poller->id()->value] = $poller->address->value;
            if ($poller->isCentral) {
                $centralId = $poller->id()->value;
            }
        }
        $brokers = $this->configuredBrokerRepository->findByPollers($pollerIds);
        $published = $this->publish($pollers);

        $failures = [];
        $outdated = [];
        $statistics = [];
        foreach ($brokers as $broker) {
            $publishedBroker = $published[$broker->pollerId->value][$broker->name] ?? null;
            if (! $publishedBroker instanceof PublishedBroker) {
                $failures[$broker->id] = MapNodeFailureEnum::NotEnabled;
                continue;
            }
            if ($publishedBroker->failure instanceof StatisticsFailureEnum) {
                $failures[$broker->id] = MapNodeFailureEnum::ofStatistics($publishedBroker->failure);
            }
            if (! $publishedBroker->statistics instanceof BrokerStatistics) {
                continue;
            }
            $outdated[$broker->id] = $publishedBroker->statistics->isOutdated($this->clock->now());
            // what it did long ago tells nothing of its links now
            if (! $outdated[$broker->id]) {
                $statistics[$broker->id] = $publishedBroker->statistics;
            }
        }
        $map = $this->mapBuilder->build($brokers, $addresses, $centralId, $this->configuredBrokerRepository->findPollerAddresses(), $statistics);

        return new PollerPerformanceResource(
            isCollectionEnabled: $this->monitoredBrokerRepository->isCollectionEnabled(),
            pollers: array_values(array_map(
                fn (Poller $poller): PollerActivityOutput => $this->activity($poller, $activities[$poller->id()->value] ?? new EngineActivity()),
                $pollers->toArray(),
            )),
            nodes: array_values(array_map(
                static fn (MapNode $node): MapNodeOutput => new MapNodeOutput(
                    id: $node->id,
                    kind: $node->kind,
                    name: $node->name,
                    pollerId: $node->pollerId?->value,
                    failure: $failures[$node->brokerId] ?? null,
                    isOutdated: $outdated[$node->brokerId] ?? false,
                ),
                $map->nodes->toArray(),
            )),
            links: array_values(array_map(
                static fn (MapLink $link): MapLinkOutput => new MapLinkOutput(
                    source: $link->source,
                    target: $link->target,
                    name: $link->name,
                    state: $link->state,
                    eventsPerSecond: $link->eventsPerSecond === null ? null : round($link->eventsPerSecond, 2),
                    queuedEvents: $link->queuedEvents,
                    isEncrypted: $link->isEncrypted,
                ),
                $map->links->toArray(),
            )),
        );
    }

    /**
     * @param Collection<Poller> $pollers
     *
     * @return array<int, array<string, PublishedBroker>> by id of poller, then by name of broker
     */
    private function publish(Collection $pollers): array
    {
        $published = [];
        foreach ($pollers as $poller) {
            foreach ($this->monitoredBrokerRepository->findByPoller($poller->id(), $poller->isCentral) as $broker) {
                try {
                    $publishedBroker = new PublishedBroker($broker->name, $this->reader->read($broker));
                } catch (BrokerStatisticsUnavailableException $exception) {
                    $publishedBroker = new PublishedBroker($broker->name, failure: $exception->failure);
                }
                $published[$poller->id()->value][$broker->name] = $publishedBroker;
            }
        }

        return $published;
    }

    private function activity(Poller $poller, EngineActivity $activity): PollerActivityOutput
    {
        return new PollerActivityOutput(
            id: $poller->id()->value,
            name: $poller->name->value,
            isLocal: $poller->isCentral,
            state: $activity->state,
            version: $activity->version,
            startedAt: $activity->startedAt,
            lastAliveAt: $activity->lastAliveAt,
            hostCheckLatency: $activity->hostCheckLatency,
            serviceCheckLatency: $activity->serviceCheckLatency,
            hostCheckExecutionTime: $activity->hostCheckExecutionTime,
            serviceCheckExecutionTime: $activity->serviceCheckExecutionTime,
        );
    }
}
