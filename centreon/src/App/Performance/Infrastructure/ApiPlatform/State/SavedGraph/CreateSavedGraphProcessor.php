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

namespace App\Performance\Infrastructure\ApiPlatform\State\SavedGraph;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Performance\Domain\Exception\SavedGraphLimitReachedException;
use App\Performance\Domain\Model\SavedGraph;
use App\Performance\Domain\Repository\SavedGraphRepository;
use App\Performance\Infrastructure\ApiPlatform\Resource\SavedGraph\SavedGraphResource;
use App\Performance\Infrastructure\ApiPlatform\State\VisibleMetrics;
use Webmozart\Assert\Assert;

/**
 * Saves a graph for the logged-in user, with metrics they may see only.
 *
 * @implements ProcessorInterface<SavedGraphResource, SavedGraphResource>
 */
final readonly class CreateSavedGraphProcessor implements ProcessorInterface
{
    public function __construct(
        private SavedGraphRepository $repository,
        private SavedGraphOwner $owner,
        private VisibleMetrics $visibleMetrics,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): SavedGraphResource
    {
        Assert::isInstanceOf($data, SavedGraphResource::class);
        $credentialUser = $this->owner->credentialUser();
        $ownerId = $credentialUser->credential->userId->value;

        $metricIds = SavedGraphInput::metricIds($data);
        $display = SavedGraphInput::display($data, $metricIds);
        [$timePeriod, $customPeriod] = SavedGraphInput::period($data);
        $this->visibleMetrics->require($credentialUser->credential->actingUser(), $metricIds, 'metricIds');

        if ($this->repository->countOwnedBy($ownerId) >= SavedGraph::MAX_PER_OWNER) {
            throw new SavedGraphLimitReachedException();
        }

        $graph = $this->repository->add(SavedGraph::create(
            ownerId: $ownerId,
            name: trim($data->name),
            metricIds: $metricIds,
            timePeriod: $timePeriod,
            display: $display,
            now: new \DateTimeImmutable(),
            customPeriod: $customPeriod,
        ));

        return SavedGraphResource::fromModel($graph);
    }
}
