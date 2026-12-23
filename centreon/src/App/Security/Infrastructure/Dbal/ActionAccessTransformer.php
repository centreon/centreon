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

use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessId;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @phpstan-import-type RowTypeAlias from DbalActionAccessRepository
 *
 * @implements TransformerInterface<RowTypeAlias, ActionAccess>
 */
final readonly class ActionAccessTransformer implements TransformerInterface
{
    /**
     * @param RowTypeAlias $from
     */
    public function transform(mixed $from): ActionAccess
    {
        return new ActionAccess(
            id: new ActionAccessId((int) $from['acl_action_id']),
            name: new ActionAccessName($this->decode($from['acl_action_name'])),
            description: $this->decode((string) $from['acl_action_description']),
            isActivated: $from['acl_action_activate'] === '1',
            accessGroupIds: $from['access_group_ids'],
            actions: $from['actions'],
        );
    }

    /**
     * Legacy stores some texts with HTML entities.
     */
    private function decode(string $text): string
    {
        return html_entity_decode($text, \ENT_QUOTES, 'UTF-8');
    }
}
