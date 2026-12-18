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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\MediaFolder;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\MonitoringConfiguration\Application\Command\CreateMediaFolderCommand;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\MediaFolder\CreateMediaFolderInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\MediaFolder\MediaFolderResource;
use App\Shared\Application\Command\CommandBus;
use Webmozart\Assert\Assert;

/**
 * @implements ProcessorInterface<CreateMediaFolderInput, MediaFolderResource>
 */
final readonly class CreateMediaFolderProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private MediaFolderResourceBuilder $builder,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): MediaFolderResource
    {
        Assert::isInstanceOf($data, CreateMediaFolderInput::class);

        $folder = $this->commandBus->execute(new CreateMediaFolderCommand(
            name: new MediaDirectory($data->name),
            comment: $data->comment,
        ));
        Assert::isInstanceOf($folder, MediaFolder::class);

        return $this->builder->build([$folder])[0];
    }
}
