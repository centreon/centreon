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

namespace App\Security\Infrastructure\ApiPlatform\State\ResourceAccess;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Repository\ResourceAccessConfigurationRepository;
use App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess\ResourceAccessResource;
use Webmozart\Assert\Assert;

/**
 * @implements ProviderInterface<ResourceAccessResource>
 */
final readonly class GetResourceAccessProvider implements ProviderInterface
{
    public function __construct(
        private ResourceAccessConfigurationRepository $repository,
        private ResourceAccessResourceBuilder $resourceBuilder,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ResourceAccessResource
    {
        Assert::keyExists($uriVariables, 'id');
        Assert::integer($uriVariables['id']);

        return $this->resourceBuilder->build($this->repository->getById(new ResourceAccessId($uriVariables['id'])));
    }
}
