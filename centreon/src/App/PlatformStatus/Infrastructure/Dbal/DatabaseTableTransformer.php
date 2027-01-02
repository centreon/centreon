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

namespace App\PlatformStatus\Infrastructure\Dbal;

use App\PlatformStatus\Domain\Model\Databases\DatabaseTable;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @phpstan-type TableRowTypeAlias array{
 *     name: string,
 *     row_count: int|string|null,
 *     data_size: int|string|null,
 *     index_size: int|string|null,
 *     free_size: int|string|null,
 * }
 *
 * @implements TransformerInterface<TableRowTypeAlias, DatabaseTable>
 */
final readonly class DatabaseTableTransformer implements TransformerInterface
{
    /**
     * @param TableRowTypeAlias $from
     */
    public function transform(mixed $from): DatabaseTable
    {
        return new DatabaseTable(
            name: $from['name'],
            rowCount: (int) $from['row_count'],
            dataSize: (int) $from['data_size'],
            indexSize: (int) $from['index_size'],
            freeSize: (int) $from['free_size'],
        );
    }
}
