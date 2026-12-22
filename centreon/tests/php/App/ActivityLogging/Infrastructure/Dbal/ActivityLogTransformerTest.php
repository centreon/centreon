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

namespace Tests\App\ActivityLogging\Infrastructure\Dbal;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\Actor;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Infrastructure\Dbal\ActivityLogTransformer;
use App\ActivityLogging\Infrastructure\Dbal\DbalActivityLogRepository;
use App\ActivityLogging\Infrastructure\Dbal\StoredNameDecoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type LogRowTypeAlias from DbalActivityLogRepository
 */
final class ActivityLogTransformerTest extends TestCase
{
    private ActivityLogTransformer $transformer;

    private string $timeZone;

    protected function setUp(): void
    {
        $this->transformer = new ActivityLogTransformer(new StoredNameDecoder());
        $this->timeZone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timeZone);
    }

    public function testItBuildsTheLogWithItsDetailsInTheServerTimeZone(): void
    {
        date_default_timezone_set('Europe/Paris');

        $log = $this->transformer->transform([
            'row' => $this->row(id: 12, date: 1_700_000_000, objectId: 34, contactId: 5),
            'details' => ['host_name' => 'srv1', 'host_alias' => ''],
        ]);

        self::assertSame(12, $log->id()->value);
        self::assertSame('2023-11-14T23:13:20+01:00', $log->performedAt->format(\DATE_ATOM));
        self::assertSame(34, $log->target->id->value);
        self::assertSame(TargetTypeEnum::Host, $log->target->type);
        self::assertSame(ActionEnum::Update, $log->action);
        self::assertEquals(new Actor(new ActorId(5)), $log->actor);
        self::assertSame(['host_name' => 'srv1', 'host_alias' => ''], $log->details);
    }

    public function testItDecodesTheStoredName(): void
    {
        $log = $this->transformer->transform(['row' => $this->row(objectName: 'R&amp;D#S#web'), 'details' => []]);

        self::assertSame('R&D/web', $log->target->name->value);
    }

    #[DataProvider('provideSystemContacts')]
    public function testItReadsASystemChangeWithoutActor(?int $contactId): void
    {
        $log = $this->transformer->transform(['row' => $this->row(contactId: $contactId), 'details' => []]);

        self::assertNull($log->actor);
    }

    /**
     * @return iterable<string, array{?int}>
     */
    public static function provideSystemContacts(): iterable
    {
        yield 'no contact' => [null];

        yield 'contact zero' => [0];
    }

    #[DataProvider('provideActionTokens')]
    public function testItMapsEveryActionToken(string $token, ActionEnum $expected): void
    {
        $log = $this->transformer->transform(['row' => $this->row(actionType: $token), 'details' => []]);

        self::assertSame($expected, $log->action);
    }

    /**
     * @return iterable<string, array{string, ActionEnum}>
     */
    public static function provideActionTokens(): iterable
    {
        yield 'a' => ['a', ActionEnum::Add];

        yield 'c' => ['c', ActionEnum::Update];

        yield 'd' => ['d', ActionEnum::Delete];

        yield 'enable' => ['enable', ActionEnum::Enable];

        yield 'disable' => ['disable', ActionEnum::Disable];

        yield 'mc' => ['mc', ActionEnum::MassChange];
    }

    #[DataProvider('provideTypeTokens')]
    public function testItMapsEveryTypeToken(string $token, TargetTypeEnum $expected): void
    {
        $log = $this->transformer->transform(['row' => $this->row(objectType: $token), 'details' => []]);

        self::assertSame($expected, $log->target->type);
    }

    /**
     * @return iterable<string, array{string, TargetTypeEnum}>
     */
    public static function provideTypeTokens(): iterable
    {
        $tokens = [
            'command' => TargetTypeEnum::Command,
            'commands' => TargetTypeEnum::Command,
            'timeperiod' => TargetTypeEnum::TimePeriod,
            'contact' => TargetTypeEnum::Contact,
            'contactgroup' => TargetTypeEnum::ContactGroup,
            'host' => TargetTypeEnum::Host,
            'hostgroup' => TargetTypeEnum::HostGroup,
            'service' => TargetTypeEnum::Service,
            'servicegroup' => TargetTypeEnum::ServiceGroup,
            'traps' => TargetTypeEnum::Trap,
            'traps_group' => TargetTypeEnum::TrapGroup,
            'escalation' => TargetTypeEnum::Escalation,
            'host dependency' => TargetTypeEnum::HostDependency,
            'hostgroup dependency' => TargetTypeEnum::HostGroupDependency,
            'service dependency' => TargetTypeEnum::ServiceDependency,
            'servicegroup dependency' => TargetTypeEnum::ServiceGroupDependency,
            'metaservice dependency' => TargetTypeEnum::MetaServiceDependency,
            'poller' => TargetTypeEnum::Poller,
            'engine' => TargetTypeEnum::Engine,
            'broker' => TargetTypeEnum::Broker,
            'resources' => TargetTypeEnum::Resource,
            'resource' => TargetTypeEnum::Resource,
            'meta' => TargetTypeEnum::MetaService,
            'access group' => TargetTypeEnum::AccessGroup,
            'menu access' => TargetTypeEnum::MenuAccess,
            'resource access' => TargetTypeEnum::ResourceAccess,
            'action access' => TargetTypeEnum::ActionAccess,
            'manufacturer' => TargetTypeEnum::Manufacturer,
            'hostcategories' => TargetTypeEnum::HostCategory,
            'servicecategories' => TargetTypeEnum::ServiceCategory,
            'hostseverity' => TargetTypeEnum::HostSeverity,
            'serviceseverity' => TargetTypeEnum::ServiceSeverity,
            'ai_provider' => TargetTypeEnum::AiProvider,
        ];
        foreach ($tokens as $token => $type) {
            yield $token => [$token, $type];
        }
    }

    #[DataProvider('provideUnknownTokens')]
    public function testItRejectsAnUnknownTypeOrAction(string $objectType, string $actionType): void
    {
        $this->expectException(\RuntimeException::class);

        $this->transformer->transform(['row' => $this->row(objectType: $objectType, actionType: $actionType), 'details' => []]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideUnknownTokens(): iterable
    {
        yield 'type' => ['unknown', 'c'];

        yield 'action' => ['host', 'unknown'];
    }

    /**
     * @return LogRowTypeAlias
     */
    private function row(
        int $id = 1,
        int $date = 1_700_000_000,
        int $objectId = 2,
        string $objectName = 'srv1',
        string $objectType = 'host',
        string $actionType = 'c',
        ?int $contactId = 3,
    ): array {
        return [
            'action_log_id' => $id,
            'action_log_date' => $date,
            'object_id' => $objectId,
            'object_name' => $objectName,
            'object_type' => $objectType,
            'action_type' => $actionType,
            'log_contact_id' => $contactId,
        ];
    }
}
