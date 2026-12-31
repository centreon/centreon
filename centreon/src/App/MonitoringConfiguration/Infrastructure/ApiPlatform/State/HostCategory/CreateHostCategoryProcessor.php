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

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\MonitoringConfiguration\Application\Command\CreateHostCategoryCommand;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryAlias;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryComment;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\HostCategory\CreateHostCategoryInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\HostCategory\HostCategoryResource;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\Collection;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * @implements ProcessorInterface<CreateHostCategoryInput, HostCategoryResource>
 */
final readonly class CreateHostCategoryProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
        private HostCategoryResourceBuilder $resourceBuilder,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): HostCategoryResource
    {
        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);
        Assert::string($data->name);
        Assert::string($data->alias);
        $actor = $credentialUser->credential->actingUser();

        // A repeated id is tolerated, not stored twice: hostcategories_relation has no unique key.
        $command = new CreateHostCategoryCommand(
            name: HostCategoryName::fromUserInput($data->name),
            alias: HostCategoryAlias::fromUserInput($data->alias),
            actor: $actor,
            comment: $data->comment !== null && $data->comment !== '' ? new HostCategoryComment($data->comment) : null,
            activated: $data->activated,
            hostIds: new Collection(
                array_map(static fn (int $id): HostId => new HostId($id), array_values(array_unique($data->hostIds))),
                HostId::class,
            ),
            hostTemplateIds: new Collection(
                array_map(static fn (int $id): HostTemplateId => new HostTemplateId($id), array_values(array_unique($data->hostTemplateIds))),
                HostTemplateId::class,
            ),
        );

        $hostCategory = $this->commandBus->execute($command);
        Assert::isInstanceOf($hostCategory, HostCategory::class);

        return $this->resourceBuilder->build($hostCategory, $actor);
    }
}
