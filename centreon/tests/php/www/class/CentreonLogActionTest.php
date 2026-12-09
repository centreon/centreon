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

use CentreonDB;
use CentreonLogAction;
use PHPUnit\Framework\TestCase;

/**
 * The before/after Administration > Logs shows for the lines of an object.
 */
class CentreonLogActionTest extends TestCase
{
    private mixed $previousPearDbo = null;

    protected function setUp(): void
    {
        $this->previousPearDbo = $GLOBALS['pearDBO'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['pearDBO'] = $this->previousPearDbo;
    }

    /**
     * Each macro has its own key: a changed value shows its before/after, even one only a loose comparison finds
     * equal ('22' and '022'), a removed macro shows its last value, and one added again is not compared with it.
     */
    public function testTheMacroKeysShowTheBeforeAfterOfEachMacro(): void
    {
        $this->givenLines([
            1 => ['macroInput' => 'OS,PORT', 'macro_OS' => 'linux', 'macro_PORT' => '22'],
            2 => ['macroInput' => 'OS,PORT', 'macro_OS' => 'linux', 'macro_PORT' => '022'],
            3 => ['macroInput' => 'OS', 'macro_OS' => 'linux'],
            4 => ['macroInput' => 'OS,PORT', 'macro_OS' => 'linux', 'macro_PORT' => '443'],
        ]);

        self::assertSame(
            [
                [1, 'macroInput', '', 'OS,PORT'],
                [1, 'macro_OS', '', 'linux'],
                [1, 'macro_PORT', '', '22'],
                [2, 'macro_PORT', '22', '022'],
                [3, 'macroInput', 'OS,PORT', 'OS'],
                [3, 'macro_PORT', '022', ''],
                [4, 'macroInput', 'OS', 'OS,PORT'],
                [4, 'macro_PORT', '', '443'],
            ],
            $this->modifications(),
        );
    }

    /**
     * A line of the legacy form has no macro key and may have changed a value: the next macro key is shown as new,
     * never with an outdated "before".
     */
    public function testAfterALineOfTheLegacyFormAMacroKeyIsShownAsNew(): void
    {
        $this->givenLines([
            1 => ['macroInput' => 'OS,PORT', 'macro_OS' => 'linux', 'macro_PORT' => '22'],
            2 => ['macroInput' => 'OS', 'macroValue' => 'debian'],
            3 => ['macroInput' => 'OS', 'macro_OS' => 'debian'],
        ]);

        self::assertSame(
            [
                [1, 'macroInput', '', 'OS,PORT'],
                [1, 'macro_OS', '', 'linux'],
                [1, 'macro_PORT', '', '22'],
                [2, 'macroInput', 'OS,PORT', 'OS'],
                [2, 'macroValue', '', 'debian'],
                [3, 'macro_OS', '', 'debian'],
            ],
            $this->modifications(),
        );
    }

    /**
     * A line with no macro left has every macro of the object: the removal of the last one is listed.
     */
    public function testTheRemovalOfTheLastMacroIsListed(): void
    {
        $this->givenLines([
            1 => ['macroInput' => 'PORT', 'macro_PORT' => '22'],
            2 => ['macroInput' => ''],
        ]);

        self::assertSame(
            [
                [1, 'macroInput', '', 'PORT'],
                [1, 'macro_PORT', '', '22'],
                [2, 'macroInput', 'PORT', ''],
                [2, 'macro_PORT', '22', ''],
            ],
            $this->modifications(),
        );
    }

    /**
     * The legacy form logs no macro once they are all removed: the next macro key is shown as new, never with the
     * value of the removed macro as its "before".
     */
    public function testAfterAChangeThatLogsNoMacroAMacroKeyIsShownAsNew(): void
    {
        $this->givenLines([
            1 => ['macroInput' => 'PORT', 'macro_PORT' => '22'],
            2 => ['host_name' => 'srv'],
            3 => ['macroInput' => 'PORT', 'macro_PORT' => '443'],
        ]);

        self::assertSame(
            [
                [1, 'macroInput', '', 'PORT'],
                [1, 'macro_PORT', '', '22'],
                [2, 'host_name', '', 'srv'],
                [3, 'macro_PORT', '', '443'],
            ],
            $this->modifications(),
        );
    }

    /**
     * A mass change that sends no macro leaves them as they are: the next line still shows their before/after.
     */
    public function testAMassChangeThatLogsNoMacroKeepsTheirLastValues(): void
    {
        $this->givenLines(
            [
                1 => ['macroInput' => 'PORT', 'macro_PORT' => '22'],
                2 => ['host_name' => 'srv'],
                3 => ['macroInput' => 'PORT', 'macro_PORT' => '443'],
            ],
            [2 => 'mc'],
        );

        self::assertSame(
            [
                [1, 'macroInput', '', 'PORT'],
                [1, 'macro_PORT', '', '22'],
                [2, 'host_name', '', 'srv'],
                [3, 'macro_PORT', '22', '443'],
            ],
            $this->modifications(),
        );
    }

    /**
     * @param array<int, array<string, string>> $lines the fields of each line, by action log id
     * @param array<int, string> $actionTypes the action type of a line other than a change, by action log id
     */
    private function givenLines(array $lines, array $actionTypes = []): void
    {
        $database = $this->createMock(CentreonDB::class);
        $database->method('prepare')->willReturnCallback(function (string $query) use ($lines, $actionTypes): \PDOStatement {
            $bound = [];
            $rows = [];
            $statement = $this->createMock(\PDOStatement::class);
            $statement->method('bindValue')->willReturnCallback(
                static function (string $name, mixed $value) use (&$bound): bool {
                    $bound[$name] = $value;

                    return true;
                }
            );
            $statement->method('execute')->willReturnCallback(
                static function () use ($query, $lines, $actionTypes, &$bound, &$rows): bool {
                    if (str_contains($query, 'FROM log_action')) {
                        $rows = array_map(
                            static fn (int $id): array => [
                                'action_log_id' => $id,
                                'action_log_date' => $id,
                                'action_type' => $actionTypes[$id] ?? 'c',
                            ],
                            array_keys($lines),
                        );
                    } elseif (str_contains($query, "field_name = 'refMacroPassword'")) {
                        $rows = [];
                    } else {
                        $id = $bound[':action_log_id'];
                        $rows = array_map(
                            static fn (string $name, string $value): array => [
                                'action_log_id' => $id,
                                'field_name' => $name,
                                'field_value' => $value,
                            ],
                            array_keys($lines[$id]),
                            $lines[$id],
                        );
                    }

                    return true;
                }
            );
            $statement->method('fetch')->willReturnCallback(static function () use (&$rows): array|false {
                return array_shift($rows) ?? false;
            });

            return $statement;
        });
        $GLOBALS['pearDBO'] = $database;
    }

    /**
     * @return list<array{int, string, string, string}>
     */
    private function modifications(): array
    {
        return array_values(array_map(
            static fn (array $modification): array => [
                $modification['action_log_id'],
                $modification['field_name'],
                $modification['field_value_before'],
                $modification['field_value_after'],
            ],
            (new CentreonLogAction(null))->listModification(42, 'host'),
        ));
    }
}
