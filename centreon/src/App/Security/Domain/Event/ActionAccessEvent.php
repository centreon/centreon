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

use App\Security\Domain\Aggregate\AccessActionEnum;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessId;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Shared\Domain\Event\EventInterface;

/**
 * Carries the values of the action access once changed, or before its deletion.
 */
abstract readonly class ActionAccessEvent implements EventInterface
{
    /**
     * @param list<int> $accessGroupIds
     * @param list<AccessActionEnum> $actions
     */
    final public function __construct(
        public ActionAccessId $id,
        public ActionAccessName $name,
        public string $description,
        public bool $isActivated,
        public array $accessGroupIds,
        public array $actions,
        public ActingUser $actor,
        public \DateTimeImmutable $firedAt,
    ) {
    }

    public static function of(ActionAccess $actionAccess, ActingUser $actor, \DateTimeImmutable $firedAt): static
    {
        return new static(
            id: $actionAccess->id(),
            name: $actionAccess->name,
            description: $actionAccess->description,
            isActivated: $actionAccess->isActivated,
            accessGroupIds: $actionAccess->accessGroupIds,
            actions: $actionAccess->actions,
            actor: $actor,
            firedAt: $firedAt,
        );
    }

    public function firedAt(): \DateTimeImmutable
    {
        return $this->firedAt;
    }
}
