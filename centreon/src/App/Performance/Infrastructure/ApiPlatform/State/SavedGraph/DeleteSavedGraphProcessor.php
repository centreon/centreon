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
use App\Performance\Domain\Repository\SavedGraphRepository;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Deletes one of the user's graphs, by id: 404 for anyone else's. The graph is not read first, so one that can no
 * longer be read can still be deleted.
 *
 * @implements ProcessorInterface<mixed, void>
 */
final readonly class DeleteSavedGraphProcessor implements ProcessorInterface
{
    public function __construct(
        private SavedGraphRepository $repository,
        private SavedGraphOwner $owner,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        // with read: false, API Platform has not converted the id: it is the raw segment of the URI
        $id = filter_var($uriVariables['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $ownerId = $this->owner->id();
        if (! is_int($id) || ! $this->repository->isOwnedBy($id, $ownerId)) {
            throw new NotFoundHttpException('Not Found');
        }

        $this->repository->deleteOwnedBy($id, $ownerId);
    }
}
