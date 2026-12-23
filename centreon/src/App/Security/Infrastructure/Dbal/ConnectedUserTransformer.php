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

namespace App\Security\Infrastructure\Dbal;

use App\Security\Domain\Aggregate\ConnectedUser;
use App\Security\Domain\Aggregate\UserId;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @phpstan-import-type RowTypeAlias from DbalAccessRulesReloadRepository
 *
 * @implements TransformerInterface<RowTypeAlias, ConnectedUser>
 */
final readonly class ConnectedUserTransformer implements TransformerInterface
{
    public function transform(mixed $from): ConnectedUser
    {
        return new ConnectedUser(
            id: new UserId((int) $from['contact_id']),
            name: (string) $from['contact_name'],
            sessionsCount: (int) $from['sessions_count'],
            lastActivity: (int) $from['last_activity'] > 0
                ? new \DateTimeImmutable('@' . (int) $from['last_activity'])
                : null,
            isReloadPending: (bool) $from['is_reload_pending'],
        );
    }
}
