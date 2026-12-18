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
use App\Performance\Domain\Repository\SavedGraphRepository;
use App\Performance\Infrastructure\ApiPlatform\Resource\SavedGraph\SavedGraphResource;
use Psr\Log\LoggerInterface;

/**
 * Lists the user's graphs. One that cannot be read is logged here, as the repository does not log, and left out so
 * that it does not hide the others; it can still be deleted.
 *
 * @implements ProviderInterface<SavedGraphResource>
 */
final readonly class ListSavedGraphsProvider implements ProviderInterface
{
    public function __construct(
        private SavedGraphRepository $repository,
        private SavedGraphOwner $owner,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<SavedGraphResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $owned = $this->repository->findOwnedBy($this->owner->id());
        foreach ($owned->unreadableIds as $id) {
            $this->logger->error('A saved graph cannot be read: it is left out of the list', ['saved_graph_id' => $id]);
        }

        return array_map(SavedGraphResource::fromModel(...), $owned->graphs);
    }
}
