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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory;

use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Repository\HostCategoryRepository;
use App\MonitoringConfiguration\Domain\Repository\HostRepository;
use App\MonitoringConfiguration\Domain\Repository\HostTemplateRepository;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Host\HostTemplateOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Host\RelatedHostOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\HostCategory\HostCategoryResource;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Names the category's hosts and host templates as stored, each ordered by name, and counts its hosts, leaving out
 * the hosts the actor cannot see and what no longer has a name.
 */
final readonly class HostCategoryResourceBuilder
{
    /**
     * @param TransformerInterface<HostCategory, HostCategoryResource> $transformer
     */
    public function __construct(
        #[Autowire(service: HostCategoryResourceTransformer::class)]
        private TransformerInterface $transformer,
        private HostCategoryRepository $hostCategoryRepository,
        private HostRepository $hostRepository,
        private HostTemplateRepository $hostTemplateRepository,
        private AccessScopeResolver $accessScopes,
    ) {
    }

    public function build(HostCategory $hostCategory, ActingUser $actor): HostCategoryResource
    {
        $resource = $this->transformer->transform($hostCategory);
        $resource->hosts = $this->hosts($hostCategory, $actor);
        $resource->hostTemplates = $this->hostTemplates($hostCategory);

        $counts = $this->hostCategoryRepository
            ->findLinkedHostCounts(new Collection([$hostCategory->id()], HostCategoryId::class), $actor)
            ->toArray()[$hostCategory->id()->value] ?? null;
        if ($counts !== null) {
            $resource->enabledHostsCount = $counts->enabled;
            $resource->disabledHostsCount = $counts->disabled;
        }

        return $resource;
    }

    /**
     * @return list<RelatedHostOutput>
     */
    private function hosts(HostCategory $hostCategory, ActingUser $actor): array
    {
        if (count($hostCategory->hostIds) === 0) {
            return [];
        }

        $visibleIds = $this->accessScopes->hosts($actor, $hostCategory->hostIds)->filter($hostCategory->hostIds);
        $names = $this->hostRepository->findStoredNamesByIds($visibleIds);

        $outputs = [];
        foreach ($visibleIds as $hostId) {
            if (($name = $names[$hostId->value] ?? null) !== null) {
                $outputs[] = new RelatedHostOutput($hostId->value, $name);
            }
        }

        return $this->sortedByName($outputs);
    }

    /**
     * @return list<HostTemplateOutput>
     */
    private function hostTemplates(HostCategory $hostCategory): array
    {
        if (count($hostCategory->hostTemplateIds) === 0) {
            return [];
        }

        $names = $this->hostTemplateRepository->findNamesByIds($hostCategory->hostTemplateIds)->toArray();

        $outputs = [];
        foreach ($hostCategory->hostTemplateIds as $hostTemplateId) {
            if (($name = $names[$hostTemplateId->value] ?? null) !== null) {
                $outputs[] = new HostTemplateOutput($hostTemplateId->value, $name->value);
            }
        }

        return $this->sortedByName($outputs);
    }

    /**
     * @template T of RelatedHostOutput|HostTemplateOutput
     *
     * @param list<T> $outputs
     *
     * @return list<T>
     */
    private function sortedByName(array $outputs): array
    {
        usort(
            $outputs,
            static fn (RelatedHostOutput|HostTemplateOutput $left, RelatedHostOutput|HostTemplateOutput $right): int => strcmp(mb_strtolower($left->name), mb_strtolower($right->name))
                ?: $left->id <=> $right->id,
        );

        return $outputs;
    }
}
