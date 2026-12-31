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

namespace App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryAlias;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryComment;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @phpstan-import-type RowTypeAlias from DbalHostCategoryRepository
 *
 * @implements TransformerInterface<RowTypeAlias,HostCategory>
 */
final readonly class HostCategoryTransformer implements TransformerInterface
{
    /**
     * @param RowTypeAlias $from
     */
    public function transform(mixed $from): HostCategory
    {
        $alias = $this->nullIfEmpty($from['hc_alias'] ?? null);
        $comment = $this->nullIfEmpty($from['hc_comment'] ?? null);

        return new HostCategory(
            id: new HostCategoryId($from['hc_id']),
            name: new HostCategoryName($from['hc_name']),
            alias: $alias !== null ? new HostCategoryAlias($alias) : null,
            comment: $comment !== null ? new HostCategoryComment($comment) : null,
            isActivated: ($from['hc_activate'] ?? '1') === '1',
            hostIds: new Collection(
                array_map(static fn (int $id): HostId => new HostId($id), $from['host_ids'] ?? []),
                HostId::class,
            ),
            hostTemplateIds: new Collection(
                array_map(static fn (int $id): HostTemplateId => new HostTemplateId($id), $from['host_template_ids'] ?? []),
                HostTemplateId::class,
            ),
        );
    }

    private function nullIfEmpty(?string $value): ?string
    {
        return ($value ?? '') !== '' ? $value : null;
    }
}
