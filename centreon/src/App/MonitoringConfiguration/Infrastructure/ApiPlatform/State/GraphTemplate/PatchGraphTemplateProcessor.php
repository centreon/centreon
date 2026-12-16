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

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphTemplate\GraphTemplateResource;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphTemplate\PatchGraphTemplateInput;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Infrastructure\ApiPlatform\RequestPayload;
use Symfony\Component\HttpFoundation\Request;
use Webmozart\Assert\Assert;

/**
 * @implements ProcessorInterface<PatchGraphTemplateInput, GraphTemplateResource>
 */
final readonly class PatchGraphTemplateProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private GraphTemplateCommandFactory $commandFactory,
        private GraphTemplateResourceBuilder $resourceBuilder,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): GraphTemplateResource
    {
        Assert::isInstanceOf($data, PatchGraphTemplateInput::class);
        Assert::keyExists($uriVariables, 'id');
        Assert::integer($uriVariables['id']);

        $request = $context['request'] ?? null;
        Assert::isInstanceOf($request, Request::class);

        $template = $this->commandBus->execute($this->commandFactory->patch(
            id: new GraphTemplateId($uriVariables['id']),
            input: $data,
            payload: RequestPayload::fromRequest($request),
        ));
        Assert::isInstanceOf($template, GraphTemplate::class);

        return $this->resourceBuilder->build($template);
    }
}
