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

use App\Security\Domain\Aggregate\AccessOverview\AccessSource;
use App\Security\Domain\Aggregate\AccessOverview\AccessSourceTypeEnum;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @phpstan-import-type SourceRowTypeAlias from DbalAccessOverviewRepository
 *
 * @implements TransformerInterface<SourceRowTypeAlias, AccessSource>
 */
final readonly class AccessSourceTransformer implements TransformerInterface
{
    public function transform(mixed $from): AccessSource
    {
        $through = $from['contact_group_name'] ?? $from['template_name'];

        return new AccessSource(
            ruleId: (int) $from['acl_group_id'],
            ruleName: LegacyText::decode((string) $from['acl_group_name']),
            type: match (true) {
                $from['contact_group_name'] !== null => AccessSourceTypeEnum::ContactGroup,
                $from['template_name'] !== null => AccessSourceTypeEnum::ContactTemplate,
                default => AccessSourceTypeEnum::User,
            },
            through: $through === null ? null : LegacyText::decode($through),
        );
    }
}
