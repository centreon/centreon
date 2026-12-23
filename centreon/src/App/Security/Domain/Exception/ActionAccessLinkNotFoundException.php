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

namespace App\Security\Domain\Exception;

use App\Security\Domain\Aggregate\AccessActionEnum;
use App\Shared\Domain\Exception\AggregateNotFoundException;

final class ActionAccessLinkNotFoundException extends AggregateNotFoundException
{
    /**
     * @param list<int> $ids
     */
    public static function forAccessGroups(array $ids): self
    {
        return new self(['accessGroupIds' => $ids], sprintf('Access groups not found: %s.', implode(', ', $ids)));
    }

    /**
     * @param list<AccessActionEnum> $actions
     */
    public static function forActions(array $actions): self
    {
        $ids = array_map(static fn (AccessActionEnum $action): string => $action->value, $actions);

        return new self(['actions' => $ids], sprintf('Actions not available on this platform: %s.', implode(', ', $ids)));
    }
}
