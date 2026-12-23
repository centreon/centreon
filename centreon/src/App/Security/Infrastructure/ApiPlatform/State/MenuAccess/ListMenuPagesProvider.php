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

namespace App\Security\Infrastructure\ApiPlatform\State\MenuAccess;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Security\Domain\Aggregate\MenuPage;
use App\Security\Domain\Repository\MenuPageRepository;
use App\Security\Infrastructure\ApiPlatform\Resource\MenuAccess\MenuPageOutput;

/**
 * @implements ProviderInterface<MenuPageOutput>
 */
final readonly class ListMenuPagesProvider implements ProviderInterface
{
    public function __construct(
        private MenuPageRepository $repository,
    ) {
    }

    /**
     * @return list<MenuPageOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        return array_values(array_map(
            static fn (MenuPage $page): MenuPageOutput => new MenuPageOutput($page->id, $page->name, $page->parentId, $page->section, $page->hasReadOnlyRight),
            $this->repository->findAll()->toArray(),
        ));
    }
}
