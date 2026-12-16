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

namespace Tests\Core\Macro\Application;

use Core\ActionLog\Domain\Model\ActionLog;
use Core\Macro\Application\HostMacroActionLogWriter;
use Core\Macro\Domain\Model\Macro;
use Core\Macro\Domain\Model\MacroDifference;
use PHPUnit\Framework\TestCase;
use Tests\Core\Macro\Application\Double\SpyWriteActionLogRepository;

final class HostMacroActionLogWriterTest extends TestCase
{
    private const HOST_ID = 12;
    private const HOST_NAME = 'host-name';
    private const USER_ID = 3;

    private SpyWriteActionLogRepository $actionLogRepository;

    private HostMacroActionLogWriter $writer;

    protected function setUp(): void
    {
        $this->actionLogRepository = new SpyWriteActionLogRepository();
        $this->writer = new HostMacroActionLogWriter($this->actionLogRepository);
    }

    public function testNothingIsWrittenWhenTheMacrosDidNotChange(): void
    {
        $macro = $this->macro('MACRO_A', 'value-a', 0);
        $macrosDiff = new MacroDifference();
        $macrosDiff->unchangedMacros = ['MACRO_A' => $macro];

        $this->writer->write(self::HOST_ID, self::HOST_NAME, self::USER_ID, ['MACRO_A' => $macro], ['MACRO_A' => $macro], $macrosDiff);

        self::assertSame([], $this->actionLogRepository->actionLogs);
    }

    public function testTheMacrosOfTheHostAreWrittenAfterAChange(): void
    {
        $macroA = $this->macro('MACRO_A', 'value-a', 0);
        $updatedMacroB = $this->macro('MACRO_B', 'new-value-b', 1);
        $addedMacroC = $this->macro('MACRO_C', 'value-c', 2);
        $removedMacroD = $this->macro('MACRO_D', 'value-d', 3);

        $macrosDiff = new MacroDifference();
        $macrosDiff->unchangedMacros = ['MACRO_A' => $macroA];
        $macrosDiff->updatedMacros = ['MACRO_B' => $updatedMacroB];
        $macrosDiff->addedMacros = ['MACRO_C' => $addedMacroC];
        $macrosDiff->removedMacros = ['MACRO_D' => $removedMacroD];

        $this->writer->write(
            self::HOST_ID,
            self::HOST_NAME,
            self::USER_ID,
            [
                'MACRO_A' => $macroA,
                'MACRO_B' => $this->macro('MACRO_B', 'old-value-b', 1),
                'MACRO_D' => $removedMacroD,
            ],
            ['MACRO_A' => $macroA, 'MACRO_B' => $updatedMacroB, 'MACRO_C' => $addedMacroC],
            $macrosDiff
        );

        self::assertCount(1, $this->actionLogRepository->actionLogs);
        $actionLog = $this->actionLogRepository->actionLogs[0];
        self::assertSame(ActionLog::OBJECT_TYPE_HOST, $actionLog->getObjectType());
        self::assertSame(self::HOST_ID, $actionLog->getObjectId());
        self::assertSame(self::HOST_NAME, $actionLog->getObjectName());
        self::assertSame(ActionLog::ACTION_TYPE_CHANGE, $actionLog->getActionType());
        self::assertSame(self::USER_ID, $actionLog->getContactId());
        self::assertSame(
            [
                'macroInput' => 'MACRO_A,MACRO_B,MACRO_C',
                'macroValue' => 'value-a,new-value-b,value-c',
            ],
            $this->actionLogRepository->details[1]
        );
    }

    public function testRemovingTheLastMacroWritesAnEmptyList(): void
    {
        $removedMacro = $this->macro('MACRO_A', 'value-a', 0);
        $macrosDiff = new MacroDifference();
        $macrosDiff->removedMacros = ['MACRO_A' => $removedMacro];

        $this->writer->write(self::HOST_ID, self::HOST_NAME, self::USER_ID, ['MACRO_A' => $removedMacro], [], $macrosDiff);

        self::assertSame(
            ['macroInput' => '', 'macroValue' => ''],
            $this->actionLogRepository->details[1]
        );
    }

    public function testInheritedMacrosNotStoredOnTheHostAreNotWritten(): void
    {
        $addedMacro = $this->macro('MACRO_A', 'value-a', 0);
        $inheritedMacro = $this->macro('MACRO_INHERITED', 'inherited-value', 0);
        $macrosDiff = new MacroDifference();
        $macrosDiff->addedMacros = ['MACRO_A' => $addedMacro];
        $macrosDiff->unchangedMacros = ['MACRO_INHERITED' => $inheritedMacro];

        $this->writer->write(
            self::HOST_ID,
            self::HOST_NAME,
            self::USER_ID,
            [],
            ['MACRO_A' => $addedMacro, 'MACRO_INHERITED' => $inheritedMacro],
            $macrosDiff
        );

        self::assertSame(
            ['macroInput' => 'MACRO_A', 'macroValue' => 'value-a'],
            $this->actionLogRepository->details[1]
        );
    }

    public function testPasswordValuesAreNeverWrittenInClear(): void
    {
        $macroA = $this->macro('MACRO_A', 'value-a', 0);
        $passwordMacro = $this->macro('MACRO_PASSWORD', 'secret', 1, true);
        $macrosDiff = new MacroDifference();
        $macrosDiff->unchangedMacros = ['MACRO_A' => $macroA];
        $macrosDiff->addedMacros = ['MACRO_PASSWORD' => $passwordMacro];

        $this->writer->write(
            self::HOST_ID,
            self::HOST_NAME,
            self::USER_ID,
            ['MACRO_A' => $macroA],
            ['MACRO_A' => $macroA, 'MACRO_PASSWORD' => $passwordMacro],
            $macrosDiff
        );

        $details = $this->actionLogRepository->details[1];
        self::assertStringNotContainsString('secret', (string) $details['macroValue']);
        self::assertSame('value-a,' . md5('secret'), $details['macroValue']);
        self::assertSame('1', $details['refMacroPassword']);
    }

    private function macro(string $name, string $value, int $order, bool $isPassword = false): Macro
    {
        $macro = new Macro(null, self::HOST_ID, $name, $value);
        $macro->setOrder($order);
        $macro->setIsPassword($isPassword);

        return $macro;
    }
}
