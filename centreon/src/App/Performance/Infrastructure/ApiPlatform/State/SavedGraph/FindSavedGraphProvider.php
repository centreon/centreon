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
use ApiPlatform\State\ProviderInterface;
use App\Performance\Domain\Exception\UnreadableSavedGraphException;
use App\Performance\Domain\Model\SavedGraph;
use App\Performance\Domain\Repository\SavedGraphRepository;
use App\Performance\Infrastructure\ApiPlatform\Resource\SavedGraph\SavedGraphResource;
use Psr\Log\LoggerInterface;

/**
 * Finds a graph among the user's own only: null, hence 404, for anyone else's, and for one that cannot be read,
 * which is logged here as the repository does not log. It also loads the graph a PATCH merges into.
 *
 * @implements ProviderInterface<SavedGraphResource>
 */
final readonly class FindSavedGraphProvider implements ProviderInterface
{
    public function __construct(
        private SavedGraphRepository $repository,
        private SavedGraphOwner $owner,
        private LoggerInterface $logger,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?SavedGraphResource
    {
        $id = $uriVariables['id'] ?? null;
        if (! is_int($id) || $id <= 0) {
            return null;
        }

        try {
            $graph = $this->repository->findOneOwnedBy($id, $this->owner->id());
        } catch (UnreadableSavedGraphException $exception) {
            $this->logger->error('A saved graph cannot be read: it cannot be opened', [
                'saved_graph_id' => $exception->savedGraphId,
                'exception' => $exception,
            ]);

            return null;
        }

        return $graph instanceof SavedGraph ? SavedGraphResource::fromModel($graph) : null;
    }
}
