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
use App\Performance\Domain\Exception\UnreadableSavedGraphException;
use App\Performance\Domain\Repository\SavedGraphRepository;
use App\Performance\Infrastructure\ApiPlatform\Resource\SavedGraph\SavedGraphResource;
use App\Performance\Infrastructure\ApiPlatform\State\VisibleMetrics;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Webmozart\Assert\Assert;

/**
 * Changes one of the user's graphs. FindSavedGraphProvider already answered 404 for anyone else's; the graph is
 * read again through its owner so that a concurrent delete is not undone.
 *
 * A display sent must only say how metrics of the graph are drawn; a display left out is kept, without the metrics
 * the graph no longer has.
 *
 * @implements ProcessorInterface<SavedGraphResource, SavedGraphResource>
 */
final readonly class UpdateSavedGraphProcessor implements ProcessorInterface
{
    public function __construct(
        private SavedGraphRepository $repository,
        private SavedGraphOwner $owner,
        private VisibleMetrics $visibleMetrics,
        private RequestStack $requestStack,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): SavedGraphResource
    {
        Assert::isInstanceOf($data, SavedGraphResource::class);
        Assert::integer($data->id);
        $credentialUser = $this->owner->credentialUser();

        try {
            $stored = $this->repository->findOneOwnedBy($data->id, $credentialUser->credential->userId->value);
        } catch (UnreadableSavedGraphException $exception) {
            // the repository does not log: the failure is logged here, where it becomes a 404
            $this->logger->error('A saved graph cannot be read: it cannot be changed', [
                'saved_graph_id' => $exception->savedGraphId,
                'exception' => $exception,
            ]);
            $stored = null;
        }
        if (! $stored instanceof \App\Performance\Domain\Model\SavedGraph) {
            throw new NotFoundHttpException('Not Found');
        }

        $patchedKeys = $this->patchedKeys($context);
        $metricIds = SavedGraphInput::metricIds($data);
        $display = in_array('display', $patchedKeys, true) ? SavedGraphInput::display($data, $metricIds) : $stored->display;
        [$timePeriod, $customPeriod] = SavedGraphInput::period($data, $patchedKeys);
        $this->visibleMetrics->require($credentialUser->credential->actingUser(), $metricIds, 'metricIds');

        $graph = $stored->change(
            trim($data->name),
            $metricIds,
            $timePeriod,
            $display,
            $this->clock->now(),
            $customPeriod,
        );
        $this->repository->update($graph);

        return SavedGraphResource::fromModel($graph);
    }

    /**
     * The graph sent is the stored one merged with the patch: only the patch itself tells which keys it changes.
     *
     * @param array<string, mixed> $context
     *
     * @return list<string>
     */
    private function patchedKeys(array $context): array
    {
        $request = $context['request'] ?? $this->requestStack->getCurrentRequest();
        Assert::isInstanceOf($request, Request::class);

        return array_map(strval(...), array_keys($request->toArray()));
    }
}
