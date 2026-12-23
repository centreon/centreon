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

use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Aggregate\ResourceAccessTargets;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @phpstan-import-type RowTypeAlias from DbalResourceAccessConfigurationRepository
 *
 * @implements TransformerInterface<RowTypeAlias, ResourceAccess>
 */
final readonly class ResourceAccessTransformer implements TransformerInterface
{
    /**
     * @param RowTypeAlias $from
     */
    public function transform(mixed $from): ResourceAccess
    {
        return new ResourceAccess(
            id: new ResourceAccessId((int) $from['acl_res_id']),
            name: new ResourceAccessName($this->decode($from['acl_res_name'])),
            description: $this->decode((string) $from['acl_res_alias']),
            comment: $this->decode((string) $from['acl_res_comment']),
            isActivated: $from['acl_res_activate'] === '1',
            accessGroupIds: $from['access_group_ids'],
            targets: new ResourceAccessTargets($from['target_ids'], $from['includes_all']),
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
