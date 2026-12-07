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

namespace Tests\www\class;

use CentreonLogAction;
use PHPUnit\Framework\TestCase;
use Tests\www\class\Double\FakeLogActionDatabase;

require_once __DIR__ . '/../../../../www/class/centreonLogAction.class.php';

class CentreonLogActionTest extends TestCase
{
    private mixed $previousPearDBO = null;

    protected function setUp(): void
    {
        $this->previousPearDBO = $GLOBALS['pearDBO'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['pearDBO'] = $this->previousPearDBO;
    }

    public function testEachMacroValueChangeIsListed(): void
    {
        $modifications = $this->listMacroValueModifications([
            1 => [['macroInput', 'A'], ['macroValue', 'v1']],
            2 => [['macroInput', 'A'], ['macroValue', 'v2']],
            3 => [['macroInput', 'A'], ['macroValue', 'v3']],
        ]);

        self::assertSame(
            [
                [1, '', 'v1'],
                [2, 'v1', 'v2'],
                [3, 'v2', 'v3'],
            ],
            $modifications
        );
    }

    public function testUnchangedMacroValueIsNotListed(): void
    {
        $modifications = $this->listMacroValueModifications([
            1 => [['macroValue', 'v1']],
            2 => [['macroValue', 'v1'], ['service_alias', 'alias']],
        ]);

        self::assertSame([[1, '', 'v1']], $modifications);
    }

    public function testPasswordsAreHiddenWhenAnotherMacroChanges(): void
    {
        $modifications = $this->listMacroValueModifications([
            1 => [['macroValue', 'hash1,v1'], ['refMacroPassword', '0']],
            2 => [['macroValue', 'hash1,v2'], ['refMacroPassword', '0']],
        ]);

        self::assertSame(
            [
                [1, '', CentreonLogAction::PASSWORD_AFTER . ',v1'],
                [2, CentreonLogAction::PASSWORD_BEFORE . ',v1', CentreonLogAction::PASSWORD_AFTER . ',v2'],
            ],
            $modifications
        );
    }

    public function testUnchangedPasswordMacroIsNotListed(): void
    {
        $modifications = $this->listMacroValueModifications([
            1 => [['macroValue', 'hash1'], ['refMacroPassword', '0']],
            2 => [['macroValue', 'hash1'], ['refMacroPassword', '0']],
        ]);

        self::assertSame([[1, '', CentreonLogAction::PASSWORD_AFTER]], $modifications);
    }

    public function testPasswordChangeIsListedWithHiddenValues(): void
    {
        $modifications = $this->listMacroValueModifications([
            1 => [['macroValue', 'hash1'], ['refMacroPassword', '0']],
            2 => [['macroValue', 'hash2'], ['refMacroPassword', '0']],
        ]);

        self::assertSame(
            [
                [1, '', CentreonLogAction::PASSWORD_AFTER],
                [2, CentreonLogAction::PASSWORD_BEFORE, CentreonLogAction::PASSWORD_AFTER],
            ],
            $modifications
        );
    }

    /**
     * Runs listModification() on the given logs and keeps the macroValue rows as [logId, before, after].
     *
     * @param array<int, list<array{string, string}>> $logs fields of each log, by log id, in chronological order
     *
     * @return list<array{int, string, string}>
     */
    private function listMacroValueModifications(array $logs): array
    {
        $GLOBALS['pearDBO'] = new FakeLogActionDatabase($logs);

        $logAction = new CentreonLogAction(null);
        $modifications = [];
        foreach ($logAction->listModification(1, 'service') as $modification) {
            if ($modification['field_name'] === 'macroValue') {
                $modifications[] = [
                    (int) $modification['action_log_id'],
                    $modification['field_value_before'],
                    $modification['field_value_after'],
                ];
            }
        }

        return $modifications;
    }
}
