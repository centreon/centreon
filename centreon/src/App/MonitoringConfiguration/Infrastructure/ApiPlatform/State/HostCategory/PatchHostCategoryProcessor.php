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
use App\MonitoringConfiguration\Application\Command\ListChange;
use App\MonitoringConfiguration\Application\Command\PatchHostCategoryCommand;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryAlias;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryComment;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\HostCategory\PatchHostCategoryInput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\NoValue;
use App\Shared\Infrastructure\ApiPlatform\RequestPayload;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Webmozart\Assert\Assert;

/**
 * A key left out of the body becomes NoValue.
 *
 * @implements ProcessorInterface<PatchHostCategoryInput, void>
 */
final readonly class PatchHostCategoryProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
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

        $this->commandBus->execute(new PatchHostCategoryCommand(
            id: new HostCategoryId($uriVariables['id']),
            actor: $credentialUser->credential->actingUser(),
            name: $sent->has('name') ? HostCategoryName::fromUserInput($this->required($data->name)) : new NoValue(),
            alias: $sent->has('alias') ? HostCategoryAlias::fromUserInput($this->required($data->alias)) : new NoValue(),
            comment: $sent->has('comment')
                ? ($data->comment !== null && $data->comment !== '' ? new HostCategoryComment($data->comment) : null)
                : new NoValue(),
            activated: $sent->has('activated') ? $this->required($data->activated) : new NoValue(),
            hostIds: $this->listChange(
                $sent,
                'host_ids',
                $data->hostIds,
                $data->hostIdsToAdd,
                $data->hostIdsToRemove,
                static fn (int $id): HostId => new HostId($id),
            ),
            hostTemplateIds: $this->listChange(
                $sent,
                'host_template_ids',
                $data->hostTemplateIds,
                $data->hostTemplateIdsToAdd,
                $data->hostTemplateIdsToRemove,
                static fn (int $id): HostTemplateId => new HostTemplateId($id),
            ),
        ));
    }

    /**
     * The one of the three keys of a list that was sent: the key itself replaces the list, `_to_add` adds to it,
     * `_to_remove` removes from it.
     *
     * @template T
     *
     * @param list<int> $replacement
     * @param list<int> $addition
     * @param list<int> $removal
     * @param \Closure(int): T $toValue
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
