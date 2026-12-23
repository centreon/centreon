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

namespace App\Security\Domain\Aggregate;

use Webmozart\Assert\Assert;

/**
 * A user logged in with at least one session, and to whom the access rules apply.
 */
final readonly class ConnectedUser
{
    /**
     * @param ?\DateTimeImmutable $lastActivity null when no session recorded one
     * @param bool $isReloadPending a reload was requested that no session of the user has taken into account yet
     */
    public function __construct(
        public UserId $id,
        public string $name,
        public int $sessionsCount,
        public ?\DateTimeImmutable $lastActivity,
        public bool $isReloadPending,
    ) {
        Assert::positiveInteger($sessionsCount);
    }
}
