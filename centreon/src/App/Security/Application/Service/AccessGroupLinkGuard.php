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

namespace App\Security\Application\Service;

use App\Security\Domain\Aggregate\AccessGroupLinks;
use App\Security\Domain\Aggregate\AccessGroupLinkTarget;
use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Security\Domain\Exception\AccessGroupLinkTargetNotFoundException;
use App\Security\Domain\Repository\AccessGroupConfigurationRepository;

final readonly class AccessGroupLinkGuard
{
    public function __construct(
        private AccessGroupConfigurationRepository $repository,
    ) {
    }

    /**
     * @throws AccessGroupLinkTargetNotFoundException
     */
    public function assertTargetsExist(AccessGroupLinks $links): void
    {
        foreach (AccessGroupLinkTypeEnum::cases() as $type) {
            $ids = $links->of($type);
            if ($ids === []) {
                continue;
            }

            $foundIds = array_map(
                static fn (AccessGroupLinkTarget $target): int => $target->id,
                $this->repository->findLinkTargets($type, $ids)->toArray(),
            );
            $missingIds = array_values(array_diff($ids, $foundIds));
            if ($missingIds !== []) {
                throw AccessGroupLinkTargetNotFoundException::forType($type, $missingIds);
            }
        }
    }
}
