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

namespace App\ActivityLogging\Domain\Service;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\FieldChange;
use App\Shared\Domain\Collection;

/**
 * Lists what a log changed, by replaying the logs of its target recorded before it.
 *
 * - A field is listed when it is new with a value, or differs from the value the history last recorded,
 *   compared like the legacy page: two numeric strings as numbers ("1", "01" and "1.0" are equal), anything
 *   else as text.
 * - A stored field without a name is never listed; the other fields of its log are.
 * - A delete, enable or disable lists nothing, but the fields it recorded still count for the next logs.
 * - A contact password is listed on every log recording it, as legacy does: it is stored as a new hash each time.
 * - A masked value is never returned: a masked field shows a mask as both "before" and "after", even when
 *   either side is empty.
 */
final readonly class ChangeHistoryBuilder
{
    private const ACTIONS_WITHOUT_CHANGES = [ActionEnum::Delete, ActionEnum::Enable, ActionEnum::Disable];

    public function __construct(private MaskedFieldPolicy $policy)
    {
    }

    /**
     * @param Collection<ActivityLog> $history the logs of the same target, oldest first, up to and including $log
     *
     * @return list<FieldChange> in the order the log recorded its fields
     */
    public function build(ActivityLog $log, Collection $history): array
    {
        $previousValues = [];
        $resourceIsPassword = false;
        foreach ($history as $entry) {
            if ($entry->id()->value === $log->id()->value) {
                break;
            }

            $resourceIsPassword = $resourceIsPassword || $this->policy->marksResourceAsPassword($entry);

            foreach ($entry->details as $field => $value) {
                $field = (string) $field;
                $previousValues[$field] = $value;
            }
        }

        if (in_array($log->action, self::ACTIONS_WITHOUT_CHANGES, true)) {
            return [];
        }

        $changes = [];
        foreach ($log->details as $field => $value) {
            $field = (string) $field;
            if ($field === '') {
                continue;
            }

            $change = $this->change($log, $field, $value, $previousValues[$field] ?? null, $resourceIsPassword);
            if ($change instanceof FieldChange) {
                $changes[] = $change;
            }
        }

        return $changes;
    }

    private function change(ActivityLog $log, string $field, string $value, ?string $previous, bool $resourceIsPassword): ?FieldChange
    {
        if ($this->policy->isContactPassword($field)) {
            return new FieldChange($field, MaskedFieldPolicy::MASKED_BEFORE, MaskedFieldPolicy::MASKED_AFTER);
        }

        $isUnchanged = $previous === null ? $value === '' : $this->isSameValue($previous, $value);
        if ($isUnchanged) {
            return null;
        }

        if ($this->policy->isMaskedWhole($field, $log, $resourceIsPassword)) {
            return new FieldChange($field, MaskedFieldPolicy::MASKED_BEFORE, MaskedFieldPolicy::MASKED_AFTER);
        }

        return new FieldChange($field, $previous, $value);
    }

    private function isSameValue(string $previous, string $value): bool
    {
        // legacy compares with PHP's loose equality, which <=> matches for numeric strings
        if (is_numeric($previous) && is_numeric($value)) {
            return ($previous <=> $value) === 0;
        }

        return $previous === $value;
    }
}
