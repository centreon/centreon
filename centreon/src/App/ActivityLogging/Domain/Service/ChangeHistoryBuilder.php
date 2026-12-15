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
 * Lists what a log changed, by replaying the logs of its target recorded before it, as the legacy page does.
 *
 * - A field is listed when it is new with a value, or differs from the value the history last recorded,
 *   compared as text ("1" and "01" differ).
 * - A stored field without a name is never listed; the other fields of its log are.
 * - A delete, enable or disable lists nothing, but the fields it recorded still count for the next logs.
 * - A contact password is listed on every log recording it, as legacy does: it is stored as a new hash each time.
 * - A masked value is never returned: a masked field shows a mask as both "before" and "after", even when
 *   either side is empty, and a value masked when it was recorded shows a mask as the "before" of the next log.
 * - The configuration API logs each macro value under its own "macro_<NAME>" key. On a log that lists the
 *   macro names, the last value of a macro key the log lacks is forgotten: when the log has every macro of
 *   its target (it has a macro key, or no macro at all), that macro was removed and is listed as emptied;
 *   otherwise it is a log of the legacy form, which may have changed the value. A change that does not
 *   list the macro names (the legacy form once they are all removed, a partial update) forgets them too.
 *   A forgotten macro key is listed as new on the next log, never with an outdated "before".
 */
final readonly class ChangeHistoryBuilder
{
    private const ACTIONS_WITHOUT_CHANGES = [ActionEnum::Delete, ActionEnum::Enable, ActionEnum::Disable];

    public function __construct(private MaskedFieldPolicy $policy)
    {
    }

    /**
     * Whether the log can list a change: a delete, an enable or a disable never does, so its history need not be read.
     */
    public function canListChanges(ActivityLog $log): bool
    {
        return ! in_array($log->action, self::ACTIONS_WITHOUT_CHANGES, true);
    }

    /**
     * @param Collection<ActivityLog> $history the logs of the same target, oldest first, up to and including $log
     *
     * @return Collection<FieldChange> in the order the log recorded its fields, then the removed macros
     */
    public function build(ActivityLog $log, Collection $history): Collection
    {
        /** @var array<string, array{value: string, isMasked: bool}> $previousValues */
        $previousValues = [];
        $resourceIsPassword = false;
        foreach ($history as $entry) {
            if ($entry->id()->value === $log->id()->value) {
                break;
            }

            $resourceIsPassword = $resourceIsPassword || $this->policy->marksResourceAsPassword($entry);

            foreach ($entry->details as $field => $value) {
                $field = (string) $field;
                $previousValues[$field] = [
                    'value' => $value,
                    'isMasked' => $this->policy->isMaskedWhole($field, $entry, $resourceIsPassword),
                ];
            }
            $previousValues = $this->withoutForgottenMacros($entry, $previousValues);
        }

        if (! $this->canListChanges($log)) {
            return new Collection([], FieldChange::class);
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

        return new Collection([...$changes, ...$this->removedMacros($log, $previousValues)->toArray()], FieldChange::class);
    }

    /**
     * @param array{value: string, isMasked: bool}|null $previous
     */
    private function change(ActivityLog $log, string $field, string $value, ?array $previous, bool $resourceIsPassword): ?FieldChange
    {
        if ($this->policy->isContactPassword($field)) {
            return new FieldChange($field, MaskedFieldPolicy::MASKED_BEFORE, MaskedFieldPolicy::MASKED_AFTER);
        }

        $isUnchanged = $previous === null ? $value === '' : $previous['value'] === $value;
        if ($isUnchanged) {
            return null;
        }

        if ($this->policy->isMaskedWhole($field, $log, $resourceIsPassword)) {
            return new FieldChange($field, MaskedFieldPolicy::MASKED_BEFORE, MaskedFieldPolicy::MASKED_AFTER);
        }

        if ($previous !== null && $previous['isMasked']) {
            return new FieldChange($field, MaskedFieldPolicy::MASKED_BEFORE, $value);
        }

        return new FieldChange($field, $previous['value'] ?? null, $value);
    }

    /**
     * The macros a log listing every macro of its target no longer has, listed as emptied.
     *
     * @param array<string, array{value: string, isMasked: bool}> $previousValues
     *
     * @return Collection<FieldChange>
     */
    private function removedMacros(ActivityLog $log, array $previousValues): Collection
    {
        if (! $this->hasEveryMacro($log)) {
            return new Collection([], FieldChange::class);
        }

        $removed = [];
        foreach ($previousValues as $field => $previous) {
            $field = (string) $field;
            if (! $this->policy->isApiMacroFieldName($field)) {
                continue;
            }
            if (array_key_exists($field, $log->details)) {
                continue;
            }
            if ($previous['value'] === '') {
                continue;
            }

            $removed[] = $previous['isMasked']
                ? new FieldChange($field, MaskedFieldPolicy::MASKED_BEFORE, MaskedFieldPolicy::MASKED_AFTER)
                : new FieldChange($field, $previous['value'], null);
        }

        return new Collection($removed, FieldChange::class);
    }

    /**
     * @param array<string, array{value: string, isMasked: bool}> $previousValues the values the log leaves
     *
     * @return array<string, array{value: string, isMasked: bool}>
     */
    private function withoutForgottenMacros(ActivityLog $log, array $previousValues): array
    {
        $listsMacroNames = $this->policy->listsMacroNames($log);
        if (! $listsMacroNames && $log->action !== ActionEnum::Update) {
            return $previousValues;
        }

        return array_filter(
            $previousValues,
            fn (string $field): bool => ! $this->policy->isApiMacroFieldName($field)
                || ($listsMacroNames && array_key_exists($field, $log->details)),
            ARRAY_FILTER_USE_KEY,
        );
    }

    private function hasEveryMacro(ActivityLog $log): bool
    {
        if (! $this->policy->listsMacroNames($log)) {
            return false;
        }

        if ($log->details[MaskedFieldPolicy::MACRO_NAMES_FIELD] === '') {
            return true;
        }

        return array_any(
            array_keys($log->details),
            fn (int|string $field): bool => $this->policy->isApiMacroFieldName((string) $field),
        );
    }
}
