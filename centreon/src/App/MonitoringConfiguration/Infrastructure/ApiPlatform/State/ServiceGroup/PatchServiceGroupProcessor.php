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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\MonitoringConfiguration\Application\Command\ListChange;
use App\MonitoringConfiguration\Application\Command\PatchServiceGroupCommand;
use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupComment;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Security\ResourceAccessRulePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\PatchServiceGroupInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupServiceTemplateInput;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\NoValue;
use App\Shared\Infrastructure\ApiPlatform\RequestPayload;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Webmozart\Assert\Assert;

/**
 * A key left out of the body becomes NoValue. The rule keys are read on a Cloud platform only, where they are
 * validated.
 *
 * @implements ProcessorInterface<PatchServiceGroupInput, void>
 */
final readonly class PatchServiceGroupProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
        #[Autowire(env: 'bool:default::IS_CLOUD_PLATFORM')]
        private bool $isCloudPlatform = false,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        Assert::keyExists($uriVariables, 'id');
        Assert::integer($uriVariables['id']);

        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        $request = $context['request'] ?? null;
        Assert::isInstanceOf($request, Request::class);
        $sent = RequestPayload::fromRequest($request);

        $this->commandBus->execute(new PatchServiceGroupCommand(
            id: new ServiceGroupId($uriVariables['id']),
            actor: $credentialUser->credential->actingUser(),
            name: $sent->has('name') ? ServiceGroupName::fromUserInput($this->required($data->name)) : new NoValue(),
            alias: $sent->has('alias') ? new ServiceGroupAlias(trim($this->required($data->alias))) : new NoValue(),
            geoCoordinates: $sent->has('geo_coords')
                ? ($data->geoCoords !== null && $data->geoCoords !== '' ? GeoCoordinates::fromString($data->geoCoords) : null)
                : new NoValue(),
            comment: $sent->has('comment')
                ? ($data->comment !== null && $data->comment !== '' ? new ServiceGroupComment($data->comment) : null)
                : new NoValue(),
            activated: $sent->has('activated') ? $this->required($data->activated) : new NoValue(),
            serviceIds: $this->listChange(
                $sent,
                'service_ids',
                $data->serviceIds,
                $data->serviceIdsToAdd,
                $data->serviceIdsToRemove,
                static fn (int $id): ServiceId => new ServiceId($id),
            ),
            serviceTemplates: $this->listChange(
                $sent,
                'service_templates',
                $data->serviceTemplates,
                $data->serviceTemplatesToAdd,
                $data->serviceTemplatesToRemove,
                $this->toServiceTemplatePair(...),
            ),
            resourceAccessRuleIds: $this->isCloudPlatform
                ? $this->listChange(
                    $sent,
                    'resource_access_rule_ids',
                    $data->resourceAccessRuleIds ?? [],
                    $data->resourceAccessRuleIdsToAdd ?? [],
                    $data->resourceAccessRuleIdsToRemove ?? [],
                    static fn (int $id): AccessGroupId => new AccessGroupId($id),
                )
                : new NoValue(),
            mayGiveEveryResourceAccessRule: $this->isCloudPlatform
                && $this->security->isGranted(ResourceAccessRulePermissionEnum::CanReadAndWrite->value),
        ));
    }

    /**
     * The one of the three keys of a list that was sent: the key itself replaces the list, `_to_add` adds to it,
     * `_to_remove` removes from it.
     *
     * @template U
     * @template T
     *
     * @param array<U> $replacement
     * @param array<U> $addition
     * @param array<U> $removal
     * @param \Closure(U): T $toValue
     *
     * @return NoValue|ListChange<T>
     */
    private function listChange(RequestPayload $sent, string $key, array $replacement, array $addition, array $removal, \Closure $toValue): NoValue|ListChange
    {
        return match (true) {
            $sent->has($key) => ListChange::replace(array_map($toValue, array_values($replacement))),
            $sent->has($key . '_to_add') => ListChange::add(array_map($toValue, array_values($addition))),
            $sent->has($key . '_to_remove') => ListChange::remove(array_map($toValue, array_values($removal))),
            default => new NoValue(),
        };
    }

    private function toServiceTemplatePair(ServiceGroupServiceTemplateInput $input): ServiceTemplatePair
    {
        Assert::integer($input->hostTemplateId);
        Assert::integer($input->serviceTemplateId);

        return new ServiceTemplatePair(new HostTemplateId($input->hostTemplateId), new ServiceTemplateId($input->serviceTemplateId));
    }

    /**
     * A key sent as null is refused by the input validation.
     *
     * @template T
     *
     * @param T|null $value
     *
     * @return T
     */
    private function required(mixed $value): mixed
    {
        Assert::notNull($value);

        return $value;
    }
}
