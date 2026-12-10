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

namespace App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Repository\ActivityLogRepository;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogActorOutput;
use App\MonitoringConfiguration\Domain\Aggregate\NotificationContact\NotificationContactId;
use App\MonitoringConfiguration\Domain\Aggregate\NotificationContact\NotificationContactName;
use App\MonitoringConfiguration\Domain\Repository\NotificationContactRepository;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @implements ProviderInterface<ActivityLogActorOutput>
 */
final readonly class ListActivityLogActorsProvider implements ProviderInterface
{
    /**
     * @param TransformerInterface<array{id: int, name: NotificationContactName}, ActivityLogActorOutput> $transformer
     */
    public function __construct(
        private ActivityLogRepository $repository,
        private NotificationContactRepository $contactRepository,
        #[Autowire(service: ActivityLogActorOutputTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    /**
     * @return list<ActivityLogActorOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $contactIds = array_map(
            static fn (ActorId $actorId): NotificationContactId => new NotificationContactId($actorId->value),
            $this->repository->findActorIds()->toArray(),
        );
        // a contact that no longer exists has no name and is left out
        $names = $this->contactRepository->findNamesByIds(new Collection($contactIds, NotificationContactId::class));

        $actors = [];
        /** @var NotificationContactName $name */
        foreach ($names as $contactId => $name) {
            $actors[] = $this->transformer->transform(['id' => $contactId, 'name' => $name]);
        }

        usort(
            $actors,
            static fn (ActivityLogActorOutput $left, ActivityLogActorOutput $right): int => strnatcasecmp((string) $left->name, (string) $right->name) ?: $left->id <=> $right->id,
        );

        return $actors;
    }
}
