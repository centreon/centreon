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

namespace App\Performance\Infrastructure\Dbal;

use App\Performance\Domain\Model\GraphHost;
use App\Shared\Infrastructure\TransformerInterface;
use Webmozart\Assert\Assert;

/**
 * A row of the catalog of graphed hosts as a host.
 *
 * @implements TransformerInterface<array<string, mixed>, GraphHost>
 */
final readonly class GraphHostTransformer implements TransformerInterface
{
    /**
     * @param array<string, mixed> $from
     */
    public function transform(mixed $from): GraphHost
    {
        Assert::numeric($from['host_id'] ?? null, 'Column "host_id" must be numeric.');
        Assert::string($from['host_name'] ?? null, 'Column "host_name" must be a string.');

        return new GraphHost(id: (int) $from['host_id'], name: $from['host_name']);
    }
}
