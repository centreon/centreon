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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\State\BrokerStatistics;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\Poller;
use App\MonitoringConfiguration\Domain\Exception\PollerNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\PollerRepository;
use App\PlatformStatus\Domain\Exception\BrokerStatisticsUnavailableException;
use App\PlatformStatus\Domain\Model\BrokerStatistics\MonitoredBroker;
use App\PlatformStatus\Domain\Repository\MonitoredBrokerRepository;
use App\PlatformStatus\Domain\Service\BrokerStatisticsReaderInterface;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\BrokerStatistics\BrokerOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\BrokerStatistics\BrokerStatisticsResource;
use App\PlatformStatus\Infrastructure\ApiPlatform\State\VisiblePollersCriteria;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * @implements ProviderInterface<BrokerStatisticsResource>
 */
final readonly class GetBrokerStatisticsProvider implements ProviderInterface
{
    /**
     * @param TransformerInterface<PublishedBroker, BrokerOutput> $transformer
     */
    public function __construct(
        private PollerRepository $pollerRepository,
        private VisiblePollersCriteria $visiblePollers,
        private MonitoredBrokerRepository $brokerRepository,
        private BrokerStatisticsReaderInterface $reader,
        #[Autowire(service: BrokerOutputTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    /**
     * @throws PollerNotFoundException when the poller does not exist, is disabled, or is not one the user may see
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): BrokerStatisticsResource
    {
        Assert::integer($uriVariables['pollerId']);
        $poller = $this->getVisiblePoller($uriVariables['pollerId']);

        $brokers = [];
        foreach ($this->brokerRepository->findByPoller($poller->id(), $poller->isCentral) as $broker) {
            $brokers[] = $this->transformer->transform($this->publish($broker));
        }

        return new BrokerStatisticsResource(
            pollerId: $poller->id()->value,
            pollerName: $poller->name->value,
            isLocal: $poller->isCentral,
            isCollectionEnabled: $this->brokerRepository->isCollectionEnabled(),
            brokers: $brokers,
        );
    }

    private function publish(MonitoredBroker $broker): PublishedBroker
    {
        try {
            return new PublishedBroker($broker->name, $this->reader->read($broker));
        } catch (BrokerStatisticsUnavailableException $exception) {
            return new PublishedBroker($broker->name, failure: $exception->failure);
        }
    }

    private function getVisiblePoller(int $id): Poller
    {
        foreach ($this->pollerRepository->findAll($this->visiblePollers->create()) as $poller) {
            if ($poller->id()->value === $id) {
                return $poller;
            }
        }

        throw new PollerNotFoundException(['poller_id' => $id], "Poller #{$id} not found");
    }
}
