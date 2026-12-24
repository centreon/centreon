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

namespace App\Reporting\Infrastructure\ApiPlatform\State\Availability;

use Webmozart\Assert\Assert;

/**
 * Reads the ids of a path: the routes only match positive integers.
 */
final class UriVariables
{
    /**
     * @param array<string, mixed> $uriVariables
     *
     * @return positive-int
     */
    public static function id(array $uriVariables, string $name): int
    {
        $id = filter_var($uriVariables[$name] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        Assert::positiveInteger($id, sprintf('The "%s" of the path is a positive integer.', $name));

        return $id;
    }
}
