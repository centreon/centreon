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

namespace Tests\App\ActivityLogging\Domain\Service;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\ActivityLogId;
use App\ActivityLogging\Domain\Aggregate\Actor;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Aggregate\FieldChange;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Domain\Service\ChangeHistoryBuilder;
use App\ActivityLogging\Domain\Service\MaskedFieldPolicy;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChangeHistoryBuilderTest extends TestCase
{
    private const MASK_BEFORE = '*******';
    private const MASK_AFTER = '******';

    private int $nextId = 1;

    /**
     * @param array<string, string> $flags
     */
    #[DataProvider('provideMaskedFields')]
    public function testItNeverReturnsTheStoredValueOfAMaskedField(TargetTypeEnum $type, string $field, array $flags): void
    {
        $first = $this->log($type, ActionEnum::Add, [$field => 'secret-first', ...$flags]);
        $second = $this->log($type, ActionEnum::Update, [$field => 'secret-second', ...$flags]);
        $third = $this->log($type, ActionEnum::Update, [$field => '', 'other' => 'x']);

        $rendered = [];
        foreach ([[$first], [$first, $second], [$first, $second, $third]] as $history) {
            foreach ($this->build(end($history), $history) as $change) {
                $rendered[] = $change->before;
                $rendered[] = $change->after;
            }
        }

        self::assertNotContains('secret-first', $rendered);
        self::assertNotContains('secret-second', $rendered);
        self::assertContains(self::MASK_BEFORE, $rendered);
        self::assertContains(self::MASK_AFTER, $rendered);
    }

    /**
     * @return iterable<string, array{TargetTypeEnum, string, array<string, string>}>
     */
    public static function provideMaskedFields(): iterable
    {
        yield 'contact password' => [TargetTypeEnum::Contact, 'contact_passwd', []];

        yield 'contact password confirmation' => [TargetTypeEnum::Contact, 'contact_passwd2', []];

        yield 'macro values' => [TargetTypeEnum::Host, 'macroValue', []];

        yield 'previous macro value' => [TargetTypeEnum::Service, 'macroOldValue_2', []];

        yield 'autologin key' => [TargetTypeEnum::Contact, 'contact_autologin_key', []];

        yield 'current password' => [TargetTypeEnum::Contact, 'current_password', []];

        yield 'host snmp community' => [TargetTypeEnum::Host, 'host_snmp_community', []];

        yield 'snmp community' => [TargetTypeEnum::Host, 'snmpCommunity', []];

        yield 'password resource' => [TargetTypeEnum::Resource, 'resource_line', ['is_password' => '1']];

        yield 'clapi host macro' => [TargetTypeEnum::Host, 'PASSWORD', []];

        yield 'duplicated service macro' => [TargetTypeEnum::Service, '_SNMPPASS_', []];
    }

    public function testItListsNewAndChangedFieldsInRecordingOrder(): void
    {
        $previous = $this->log(TargetTypeEnum::Command, ActionEnum::Add, [
            'a' => '1', 'b' => '2', 'c' => '3', 'leading_zero' => '1', 'decimal' => '1', 'zero' => '0', 'case' => 'abc',
        ]);
        $log = $this->log(TargetTypeEnum::Command, ActionEnum::Update, [
            'c' => '3x', 'new' => 'n', 'a' => '1', 'b' => '2y', 'new_empty' => '',
            'leading_zero' => '01', 'decimal' => '1.0', 'zero' => '', 'case' => 'ABC',
        ]);

        self::assertEquals(
            [
                new FieldChange('c', '3', '3x'),
                new FieldChange('new', null, 'n'),
                new FieldChange('b', '2', '2y'),
                new FieldChange('leading_zero', '1', '01'),
                new FieldChange('decimal', '1', '1.0'),
                new FieldChange('zero', '0', null),
                new FieldChange('case', 'abc', 'ABC'),
            ],
            $this->build($log, [$previous, $log]),
        );
    }

    public function testAMassChangeListsTheFieldsItChanged(): void
    {
        $previous = $this->log(TargetTypeEnum::Service, ActionEnum::Add, ['service_description' => 'cpu', 'service_max_check_attempts' => '3']);
        $massChange = $this->log(TargetTypeEnum::Service, ActionEnum::MassChange, ['service_max_check_attempts' => '5']);

        self::assertEquals([new FieldChange('service_max_check_attempts', '3', '5')], $this->build($massChange, [$previous, $massChange]));
    }

    public function testItSkipsAStoredFieldWithoutName(): void
    {
        $previous = $this->log(TargetTypeEnum::Command, ActionEnum::Add, ['' => 'old', 'a' => '1']);
        $log = $this->log(TargetTypeEnum::Command, ActionEnum::Update, ['' => 'new', 'a' => '2']);

        self::assertEquals([new FieldChange('a', null, '1')], $this->build($previous, [$previous]));
        self::assertEquals([new FieldChange('a', '1', '2')], $this->build($log, [$previous, $log]));
    }

    public function testItRendersEmptyValuesAsAbsent(): void
    {
        $previous = $this->log(TargetTypeEnum::Command, ActionEnum::Add, ['emptied' => 'x', 'filled' => '']);
        $log = $this->log(TargetTypeEnum::Command, ActionEnum::Update, ['emptied' => '', 'filled' => 'y']);

        $changes = $this->build($log, [$previous, $log]);

        self::assertEquals([new FieldChange('emptied', 'x', null), new FieldChange('filled', null, 'y')], $changes);
        self::assertNull($changes[0]->after);
        self::assertNull($changes[1]->before);
    }

    #[DataProvider('provideActionsWithoutChanges')]
    public function testItReturnsNoChangeForDeleteEnableDisableButReplaysTheirFields(ActionEnum $action): void
    {
        $added = $this->log(TargetTypeEnum::Command, ActionEnum::Add, ['a' => '1']);
        $withoutChanges = $this->log(TargetTypeEnum::Command, $action, ['a' => '2', 'b' => 'new']);
        $updated = $this->log(TargetTypeEnum::Command, ActionEnum::Update, ['a' => '3', 'b' => 'new']);

        self::assertSame([], $this->build($withoutChanges, [$added, $withoutChanges]));
        self::assertEquals([new FieldChange('a', '2', '3')], $this->build($updated, [$added, $withoutChanges, $updated]));
    }

    /**
     * @return iterable<string, array{ActionEnum}>
     */
    public static function provideActionsWithoutChanges(): iterable
    {
        yield 'delete' => [ActionEnum::Delete];

        yield 'enable' => [ActionEnum::Enable];

        yield 'disable' => [ActionEnum::Disable];
    }

    public function testItReturnsNoChangeWhenNothingDiffers(): void
    {
        $previous = $this->log(TargetTypeEnum::Command, ActionEnum::Add, ['a' => '1', 'b' => '']);
        $log = $this->log(TargetTypeEnum::Command, ActionEnum::Update, ['a' => '1', 'b' => '', 'c' => '']);

        self::assertSame([], $this->build($log, [$previous, $log]));
    }

    public function testItMasksContactPasswordsLikeLegacy(): void
    {
        $added = $this->log(TargetTypeEnum::Contact, ActionEnum::Add, ['contact_passwd' => 'hash', 'contact_passwd2' => '']);
        $unchanged = $this->log(TargetTypeEnum::Contact, ActionEnum::Update, ['contact_passwd' => 'hash', 'contact_passwd2' => '']);

        self::assertEquals(
            [new FieldChange('contact_passwd', self::MASK_BEFORE, self::MASK_AFTER), new FieldChange('contact_passwd2', self::MASK_BEFORE, self::MASK_AFTER)],
            $this->build($added, [$added]),
        );
        self::assertEquals(
            [new FieldChange('contact_passwd', self::MASK_BEFORE, self::MASK_AFTER), new FieldChange('contact_passwd2', self::MASK_BEFORE, self::MASK_AFTER)],
            $this->build($unchanged, [$added, $unchanged]),
        );
    }

    #[DataProvider('provideMacroTargets')]
    public function testItMasksMacroValuesWhole(TargetTypeEnum $type): void
    {
        $previous = $this->log($type, ActionEnum::Add, ['macroInput' => 'A', 'macroValue' => '70,90', 'macroOldValue_1' => 'older']);
        $log = $this->log($type, ActionEnum::Update, [
            'macroInput' => 'A,B',
            'macroValue' => '80,90',
            'refMacroPassword' => '0,2,5',
            'macroOldValue_1' => 'old',
        ]);

        self::assertEquals(
            [
                new FieldChange('macroInput', 'A', 'A,B'),
                new FieldChange('macroValue', self::MASK_BEFORE, self::MASK_AFTER),
                new FieldChange('refMacroPassword', null, '0,2,5'),
                new FieldChange('macroOldValue_1', self::MASK_BEFORE, self::MASK_AFTER),
            ],
            $this->build($log, [$previous, $log]),
        );
    }

    /**
     * @return iterable<string, array{TargetTypeEnum}>
     */
    public static function provideMacroTargets(): iterable
    {
        yield 'host log' => [TargetTypeEnum::Host];

        yield 'log of a type without field allowlist' => [TargetTypeEnum::Command];
    }

    #[DataProvider('provideCredentialFields')]
    public function testItMasksCredentialFieldsWhole(string $field): void
    {
        $previous = $this->log(TargetTypeEnum::Contact, ActionEnum::Add, [$field => 'old']);
        $log = $this->log(TargetTypeEnum::Contact, ActionEnum::Update, [$field => 'new']);

        self::assertEquals([new FieldChange($field, self::MASK_BEFORE, self::MASK_AFTER)], $this->build($log, [$previous, $log]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideCredentialFields(): iterable
    {
        yield 'autologin key' => ['contact_autologin_key'];

        yield 'current password' => ['current_password'];

        yield 'host snmp community' => ['host_snmp_community'];

        yield 'snmp community' => ['snmpCommunity'];
    }

    /**
     * @param array<string, string> $previousDetails
     */
    #[DataProvider('provideWholeMaskTransitions')]
    public function testItListsAWholeMaskedFieldOnlyWhenItsStoredValueChanged(array $previousDetails, string $value, ?FieldChange $expected): void
    {
        $history = $previousDetails === [] ? [] : [$this->log(TargetTypeEnum::Contact, ActionEnum::Add, $previousDetails)];
        $log = $this->log(TargetTypeEnum::Contact, ActionEnum::Update, ['contact_autologin_key' => $value]);
        $history[] = $log;

        self::assertEquals($expected instanceof FieldChange ? [$expected] : [], $this->build($log, $history));
    }

    /**
     * @return iterable<string, array{array<string, string>, string, ?FieldChange}>
     */
    public static function provideWholeMaskTransitions(): iterable
    {
        yield 'unchanged' => [['contact_autologin_key' => 'key'], 'key', null];

        yield 'changed' => [['contact_autologin_key' => 'key'], 'other', new FieldChange('contact_autologin_key', self::MASK_BEFORE, self::MASK_AFTER)];

        yield 'changed as text only' => [['contact_autologin_key' => '1'], '01', new FieldChange('contact_autologin_key', self::MASK_BEFORE, self::MASK_AFTER)];

        yield 'emptied' => [['contact_autologin_key' => 'key'], '', new FieldChange('contact_autologin_key', self::MASK_BEFORE, self::MASK_AFTER)];

        yield 'filled' => [['contact_autologin_key' => ''], 'key', new FieldChange('contact_autologin_key', self::MASK_BEFORE, self::MASK_AFTER)];

        yield 'new' => [[], 'key', new FieldChange('contact_autologin_key', self::MASK_BEFORE, self::MASK_AFTER)];

        yield 'new and empty' => [[], '', null];
    }

    /**
     * @param array<string, string> $laterFlags
     * @param list<FieldChange> $expected
     */
    #[DataProvider('provideLaterPasswordFlags')]
    public function testItKeepsAPasswordResourceMaskedOnTheLaterLogs(array $laterFlags, array $expected): void
    {
        $flagged = $this->log(TargetTypeEnum::Resource, ActionEnum::Add, ['resource_line' => 'secret', 'is_password' => '1']);
        $unflagged = $this->log(TargetTypeEnum::Resource, ActionEnum::Update, ['resource_line' => 'secret', ...$laterFlags]);
        $changed = $this->log(TargetTypeEnum::Resource, ActionEnum::Update, ['resource_line' => 'secret-2', ...$laterFlags]);

        self::assertEquals($expected, $this->build($changed, [$flagged, $unflagged, $changed]));
    }

    /**
     * @return iterable<string, array{array<string, string>, list<FieldChange>}>
     */
    public static function provideLaterPasswordFlags(): iterable
    {
        yield 'flag left out' => [[], [new FieldChange('resource_line', self::MASK_BEFORE, self::MASK_AFTER)]];

        yield 'flag unset' => [['is_password' => '0'], [new FieldChange('resource_line', self::MASK_BEFORE, self::MASK_AFTER)]];
    }

    #[DataProvider('provideFieldsReturnedAsStored')]
    public function testItReturnsCommandLinesArgumentsAndUrlsAsStored(TargetTypeEnum $type, string $field): void
    {
        $value = '$USER1$/check -H $HOSTADDRESS$ -a \\\'x\\\' https://example.test/?q=1';
        $log = $this->log($type, ActionEnum::Add, [$field => $value]);

        self::assertEquals([new FieldChange($field, null, $value)], $this->build($log, [$log]));
    }

    /**
     * @return iterable<string, array{TargetTypeEnum, string}>
     */
    public static function provideFieldsReturnedAsStored(): iterable
    {
        foreach (['command_line', 'argument_example', 'command_example'] as $field) {
            yield "command {$field}" => [TargetTypeEnum::Command, $field];
        }

        foreach (['command_command_id_arg1', 'command_command_id_arg2', 'checkCommandArgs', 'eventHandlerCommandArgs', 'ehi_notes_url', 'ehi_action_url'] as $field) {
            yield "host {$field}" => [TargetTypeEnum::Host, $field];
        }

        foreach (['command_command_id_arg', 'commandArguments', 'eventHandlerArguments', 'esi_notes_url', 'esi_action_url', 'noteUrl', 'actionUrl'] as $field) {
            yield "service {$field}" => [TargetTypeEnum::Service, $field];
        }

        foreach (['traps_execution_command', 'traps_customcode'] as $field) {
            yield "trap {$field}" => [TargetTypeEnum::Trap, $field];
        }

        foreach (['engine_start_command', 'engine_stop_command', 'engine_restart_command', 'engine_reload_command', 'broker_reload_command'] as $field) {
            yield "poller {$field}" => [TargetTypeEnum::Poller, $field];
        }
    }

    public function testItMasksVaultReferences(): void
    {
        $previous = $this->log(TargetTypeEnum::Host, ActionEnum::Add, ['host_snmp_community' => 'secret::hashicorp_vault::path/host::community']);
        $log = $this->log(TargetTypeEnum::Host, ActionEnum::Update, ['host_snmp_community' => 'secret::hashicorp_vault::path/host2::community']);

        self::assertEquals(
            [new FieldChange('host_snmp_community', self::MASK_BEFORE, self::MASK_AFTER)],
            $this->build($log, [$previous, $log]),
        );
    }

    /**
     * @param array<string, string> $flags
     */
    #[DataProvider('providePasswordFlags')]
    public function testItMasksAResourceValueOnlyWithThePasswordFlag(array $flags, FieldChange $expected): void
    {
        $log = $this->log(TargetTypeEnum::Resource, ActionEnum::Add, ['resource_line' => 'value', ...$flags]);

        self::assertEquals($expected, $this->build($log, [$log])[0] ?? null);
    }

    /**
     * @return iterable<string, array{array<string, string>, FieldChange}>
     */
    public static function providePasswordFlags(): iterable
    {
        yield 'password flag set' => [['is_password' => '1'], new FieldChange('resource_line', self::MASK_BEFORE, self::MASK_AFTER)];

        yield 'password flag unset' => [['is_password' => '0'], new FieldChange('resource_line', null, 'value')];

        yield 'no password flag' => [[], new FieldChange('resource_line', null, 'value')];
    }

    #[DataProvider('provideHostAndServiceFieldNames')]
    public function testItMasksUnknownHostAndServiceFields(TargetTypeEnum $type, string $field, bool $isMasked): void
    {
        $log = $this->log($type, ActionEnum::Update, [$field => 'value']);

        self::assertEquals(
            [$isMasked ? new FieldChange($field, self::MASK_BEFORE, self::MASK_AFTER) : new FieldChange($field, null, 'value')],
            $this->build($log, [$log]),
        );
    }

    /**
     * @return iterable<string, array{TargetTypeEnum, string, bool}>
     */
    public static function provideHostAndServiceFieldNames(): iterable
    {
        yield 'allowlisted host field' => [TargetTypeEnum::Host, 'host_alias', false];

        yield 'clapi macro on a host' => [TargetTypeEnum::Host, 'PASSWORD', true];

        yield 'duplicated macro on a service' => [TargetTypeEnum::Service, '_SNMPPASS_', true];

        yield 'indexed form key on a host' => [TargetTypeEnum::Host, 'macroDescription_3', false];

        yield 'allowlisted service field' => [TargetTypeEnum::Service, 'service_description', false];

        yield 'unknown field of a type without allowlist' => [TargetTypeEnum::Command, 'PASSWORD', false];
    }

    #[DataProvider('provideApiMacroTargets')]
    public function testItShowsTheMacroValuesTheConfigurationApiLogs(TargetTypeEnum $type): void
    {
        $log = $this->log($type, ActionEnum::Update, ['macroInput' => 'MACRO1,MACRO2', 'macro_MACRO1' => 'value', 'macro_MACRO2' => '******']);

        self::assertEquals(
            [
                new FieldChange('macroInput', null, 'MACRO1,MACRO2'),
                new FieldChange('macro_MACRO1', null, 'value'),
                new FieldChange('macro_MACRO2', null, '******'),
            ],
            $this->build($log, [$log]),
        );
    }

    /**
     * @return iterable<string, array{TargetTypeEnum}>
     */
    public static function provideApiMacroTargets(): iterable
    {
        yield 'host' => [TargetTypeEnum::Host];

        yield 'service' => [TargetTypeEnum::Service];
    }

    /**
     * CLAPI logs a macro under its own name, a password in clear, and never the macro names.
     *
     * @param array<string, string> $details
     */
    #[DataProvider('provideMacroKeysNotLoggedByTheApi')]
    public function testItMasksAMacroKeyTheLoggedMacroNamesDoNotList(array $details): void
    {
        $log = $this->log(TargetTypeEnum::Host, ActionEnum::Update, $details);

        self::assertContainsEquals(new FieldChange('macro_X', self::MASK_BEFORE, self::MASK_AFTER), $this->build($log, [$log]));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function provideMacroKeysNotLoggedByTheApi(): iterable
    {
        yield 'no macro names' => [['macro_X' => 'secret']];

        yield 'another macro name' => [['macroInput' => 'Y', 'macro_X' => 'secret']];

        yield 'a longer macro name' => [['macroInput' => 'X1', 'macro_X' => 'secret']];
    }

    public function testItMasksAMacroKeyWithoutName(): void
    {
        $log = $this->log(TargetTypeEnum::Host, ActionEnum::Update, ['macroInput' => '', 'macro_' => 'secret']);

        self::assertContainsEquals(new FieldChange('macro_', self::MASK_BEFORE, self::MASK_AFTER), $this->build($log, [$log]));
    }

    /**
     * PHP turns a numeric field name into an integer array key.
     */
    public function testItReplaysALogWithMacroNamesAndANumericFieldName(): void
    {
        /** @var array<string, string> $details */
        $details = ['macroInput' => 'X', '123' => 'value'];
        $log = $this->log(TargetTypeEnum::Host, ActionEnum::Update, $details);

        self::assertContainsEquals(new FieldChange('macroInput', null, 'X'), $this->build($log, [$log]));
    }

    public function testItMasksTheBeforeOfAValueMaskedWhenRecorded(): void
    {
        $clapi = $this->log(TargetTypeEnum::Host, ActionEnum::Add, ['macro_X' => 'secret']);
        $api = $this->log(TargetTypeEnum::Host, ActionEnum::Update, ['macroInput' => 'X', 'macro_X' => 'value']);

        self::assertEquals(
            [new FieldChange('macroInput', null, 'X'), new FieldChange('macro_X', self::MASK_BEFORE, 'value')],
            $this->build($api, [$clapi, $api]),
        );
    }

    public function testItListsARemovedMacroAsEmptiedAndAMacroAddedAgainAsNew(): void
    {
        $added = $this->log(TargetTypeEnum::Service, ActionEnum::Add, ['macroInput' => 'OS,PORT', 'macro_OS' => 'linux', 'macro_PORT' => '22']);
        $removed = $this->log(TargetTypeEnum::Service, ActionEnum::Update, ['macroInput' => 'OS', 'macro_OS' => 'linux']);
        $addedAgain = $this->log(TargetTypeEnum::Service, ActionEnum::Update, ['macroInput' => 'OS,PORT', 'macro_OS' => 'linux', 'macro_PORT' => '443']);

        self::assertEquals(
            [new FieldChange('macroInput', 'OS,PORT', 'OS'), new FieldChange('macro_PORT', '22', null)],
            $this->build($removed, [$added, $removed, $addedAgain]),
        );
        self::assertEquals(
            [new FieldChange('macroInput', 'OS', 'OS,PORT'), new FieldChange('macro_PORT', null, '443')],
            $this->build($addedAgain, [$added, $removed, $addedAgain]),
        );
    }

    public function testItListsTheRemovalOfTheLastMacro(): void
    {
        $added = $this->log(TargetTypeEnum::Host, ActionEnum::Add, ['macroInput' => 'PORT', 'macro_PORT' => '22']);
        $removed = $this->log(TargetTypeEnum::Host, ActionEnum::Update, ['macroInput' => '']);

        self::assertEquals(
            [new FieldChange('macroInput', 'PORT', null), new FieldChange('macro_PORT', '22', null)],
            $this->build($removed, [$added, $removed]),
        );
    }

    public function testItNeverReturnsTheValueOfARemovedMacroMaskedWhenRecorded(): void
    {
        $clapi = $this->log(TargetTypeEnum::Host, ActionEnum::Add, ['macro_X' => 'secret']);
        $removed = $this->log(TargetTypeEnum::Host, ActionEnum::Update, ['macroInput' => '']);

        self::assertEquals([new FieldChange('macro_X', self::MASK_BEFORE, self::MASK_AFTER)], $this->build($removed, [$clapi, $removed]));
    }

    public function testItDoesNotListTheRemovalOfAnEmptyMacro(): void
    {
        $added = $this->log(TargetTypeEnum::Host, ActionEnum::Add, ['macroInput' => 'EMPTY,PORT', 'macro_EMPTY' => '', 'macro_PORT' => '22']);
        $removed = $this->log(TargetTypeEnum::Host, ActionEnum::Update, ['macroInput' => 'PORT', 'macro_PORT' => '22']);

        self::assertEquals([new FieldChange('macroInput', 'EMPTY,PORT', 'PORT')], $this->build($removed, [$added, $removed]));
    }

    /**
     * The legacy form logs the macro names but no macro key, and may have changed a value: no removal is listed,
     * and the next macro key is listed as new rather than with an outdated "before".
     */
    public function testAfterALogOfTheLegacyFormAMacroKeyIsListedAsNew(): void
    {
        $api = $this->log(TargetTypeEnum::Host, ActionEnum::Add, ['macroInput' => 'OS,PORT', 'macro_OS' => 'linux', 'macro_PORT' => '22']);
        $form = $this->log(TargetTypeEnum::Host, ActionEnum::Update, ['macroInput' => 'OS', 'macroValue' => 'debian']);
        $nextApi = $this->log(TargetTypeEnum::Host, ActionEnum::Update, ['macroInput' => 'OS', 'macro_OS' => 'debian']);

        self::assertEquals(
            [new FieldChange('macroInput', 'OS,PORT', 'OS'), new FieldChange('macroValue', self::MASK_BEFORE, self::MASK_AFTER)],
            $this->build($form, [$api, $form, $nextApi]),
        );
        self::assertEquals([new FieldChange('macro_OS', null, 'debian')], $this->build($nextApi, [$api, $form, $nextApi]));
    }

    /**
     * The legacy form logs no macro once they are all removed, a partial update only the fields it changes:
     * the next macro key is listed as new. A mass change that sends no macro leaves them as they are.
     */
    #[DataProvider('provideLogsWithoutMacroNames')]
    public function testALogWithoutMacroNamesForgetsTheMacrosOnlyWhenItIsAChange(ActionEnum $action, ?string $before): void
    {
        $api = $this->log(TargetTypeEnum::Service, ActionEnum::Add, ['macroInput' => 'PORT', 'macro_PORT' => '22']);
        $withoutMacros = $this->log(TargetTypeEnum::Service, $action, ['service_description' => 'ping']);
        $nextApi = $this->log(TargetTypeEnum::Service, ActionEnum::Update, ['macroInput' => 'PORT', 'macro_PORT' => '443', 'service_description' => 'ping']);

        self::assertEquals([new FieldChange('macro_PORT', $before, '443')], $this->build($nextApi, [$api, $withoutMacros, $nextApi]));
    }

    /**
     * @return iterable<string, array{ActionEnum, ?string}>
     */
    public static function provideLogsWithoutMacroNames(): iterable
    {
        yield 'change' => [ActionEnum::Update, null];

        yield 'mass change' => [ActionEnum::MassChange, '22'];
    }

    /**
     * @param array<string, string> $details
     */
    private function log(TargetTypeEnum $type, ActionEnum $action, array $details): ActivityLog
    {
        $id = $this->nextId++;

        return new ActivityLog(
            id: new ActivityLogId($id),
            action: $action,
            actor: new Actor(new ActorId(1)),
            target: new Target(new TargetId(10), new TargetName('target'), $type),
            details: $details,
            performedAt: new \DateTimeImmutable('@' . (1_700_000_000 + $id)),
        );
    }

    /**
     * @param list<ActivityLog> $history
     *
     * @return list<FieldChange>
     */
    private function build(ActivityLog $log, array $history): array
    {
        return array_values((new ChangeHistoryBuilder(new MaskedFieldPolicy()))->build($log, new Collection($history, ActivityLog::class))->toArray());
    }
}
