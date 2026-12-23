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

namespace App\Security\Domain\Event;

use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupLinks;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Event\EventInterface;

/**
 * Carries the values of the group once changed, or before its deletion.
 */
abstract readonly class AccessGroupEvent implements EventInterface
{
    final public function __construct(
        public AccessGroupId $id,
        public AccessGroupName $name,
        public string $alias,
        public bool $isActivated,
        public AccessGroupLinks $links,
        public ActingUser $actor,
        public \DateTimeImmutable $firedAt,
    ) {
    }

    public static function of(AccessGroup $accessGroup, ActingUser $actor, \DateTimeImmutable $firedAt): static
    {
        return new static(
            id: $accessGroup->id(),
            name: $accessGroup->name,
            alias: $accessGroup->alias,
            isActivated: $accessGroup->isActivated,
            links: $accessGroup->links,
            actor: $actor,
            firedAt: $firedAt,
        );
    }

    public function firedAt(): \DateTimeImmutable
    {
        return $this->firedAt;
    }
}
