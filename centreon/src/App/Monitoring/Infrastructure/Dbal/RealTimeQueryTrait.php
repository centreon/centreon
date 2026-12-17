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

namespace App\Monitoring\Infrastructure\Dbal;

/**
 * What the queries on the real-time database share.
 */
trait RealTimeQueryTrait
{
    /**
     * A LIKE pattern matching values that contain $value, its wildcards and escape character taken literally.
     */
    private function containing(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }

    /**
     * A LIKE pattern matching values that start with $value, its wildcards and escape character taken literally.
     */
    private function startingWith(string $value): string
    {
        return addcslashes($value, '%_\\') . '%';
    }
}
