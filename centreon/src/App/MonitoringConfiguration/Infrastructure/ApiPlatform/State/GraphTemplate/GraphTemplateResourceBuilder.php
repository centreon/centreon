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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphTemplate;

use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateUsage;
use App\MonitoringConfiguration\Domain\Repository\GraphTemplateRepository;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphTemplate\GraphTemplateResource;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphTemplate\GraphTemplateUsageOutput;
use App\Shared\Domain\Collection;

/**
 * Counts the usage of the templates in three queries, whatever their number. Templates are global objects: the
 * counts are not scoped by ACL, as legacy.
 */
final readonly class GraphTemplateResourceBuilder
{
    public function __construct(
        private GraphTemplateRepository $repository,
    ) {
    }

    public function build(GraphTemplate $template): GraphTemplateResource
    {
        return $this->buildAll([$template])[0];
    }

    /**
     * @param iterable<GraphTemplate> $templates
     *
     * @return list<GraphTemplateResource> in the order of the templates
     */
    public function buildAll(iterable $templates): array
    {
        $templateList = [];
        foreach ($templates as $template) {
            $templateList[] = $template;
        }
        if ($templateList === []) {
            return [];
        }

        $usages = $this->repository->findUsages(new Collection(
            array_map(static fn (GraphTemplate $template): GraphTemplateId => $template->id(), $templateList),
            GraphTemplateId::class,
        ))->toArray();

        return array_map(
            static function (GraphTemplate $template) use ($usages): GraphTemplateResource {
                $usage = $usages[$template->id()->value] ?? new GraphTemplateUsage();

                return new GraphTemplateResource(
                    id: $template->id()->value,
                    name: $template->name->value,
                    base: $template->base,
                    minimumValue: $template->minimumValue,
                    isDefault: $template->isDefault,
                    comment: $template->comment?->value,
                    usage: new GraphTemplateUsageOutput(
                        services: $usage->services,
                        metaServices: $usage->metaServices,
                        commands: $usage->commands,
                    ),
                );
            },
            $templateList,
        );
    }
}
