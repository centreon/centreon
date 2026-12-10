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

namespace Tests\App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog;

use ApiPlatform\Metadata\Get;
use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\ConfigurationPageEnum;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Domain\Exception\ActivityLogNotFoundException;
use App\ActivityLogging\Domain\Service\ChangeHistoryBuilder;
use App\ActivityLogging\Domain\Service\MaskedFieldPolicy;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogChangesOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogChangesTargetOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogFieldChangeOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ConfigurationUrlGenerator;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\GetActivityLogChangesProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\App\ActivityLogging\Infrastructure\Double\FakeActivityLogRepository;
use Tests\App\ActivityLogging\Infrastructure\Double\FakeTargetPageRepository;

/**
 * The provider's own glue, with fakes: the requested log, its history and its page. The diff rules are pinned
 * by ChangeHistoryBuilderTest, the URLs by ConfigurationUrlGeneratorTest, the wiring and the wire format by
 * {@see GetActivityLogChangesProviderTest}.
 */
final class GetActivityLogChangesProviderLogicTest extends TestCase
{
    private FakeActivityLogRepository $repository;

    private FakeTargetPageRepository $pageRepository;

    protected function setUp(): void
    {
        $this->repository = new FakeActivityLogRepository();
        $this->pageRepository = new FakeTargetPageRepository();
    }

    public function testItDiffsTheLogAgainstItsHistoryAndLinksItsPage(): void
    {
        $this->log(ActionEnum::Add, ['command_line' => 'v1'], 1000);
        $updated = $this->log(ActionEnum::Update, ['command_line' => 'v2'], 2000);
        $this->log(ActionEnum::Update, ['command_line' => 'v3'], 3000);
        $this->pageRepository->pages['Command:10'] = ConfigurationPageEnum::Command;

        self::assertEquals(
            new ActivityLogChangesOutput(
                id: $updated->id()->value,
                date: new \DateTimeImmutable('@2000'),
                action: ActionEnum::Update,
                target: new ActivityLogChangesTargetOutput(10, TargetTypeEnum::Command, '/configuration/commands?mode=edit&id=10'),
                changes: [new ActivityLogFieldChangeOutput('command_line', 'v1', 'v2')],
            ),
            $this->provide($updated->id()->value),
        );
    }

    public function testItLeavesTheUrlOutWhenTheTargetHasNoPage(): void
    {
        $added = $this->log(ActionEnum::Add, ['command_line' => 'v1'], 1000);

        self::assertEquals(
            new ActivityLogChangesTargetOutput(10, TargetTypeEnum::Command),
            $this->provide($added->id()->value)->target,
        );
    }

    public function testItShowsAMassChangeAsAnUpdate(): void
    {
        $this->log(ActionEnum::Add, ['command_line' => 'v1'], 1000);
        $massChanged = $this->log(ActionEnum::MassChange, ['command_line' => 'v2'], 2000);

        $output = $this->provide($massChanged->id()->value);

        self::assertSame(ActionEnum::Update, $output->action);
        self::assertEquals([new ActivityLogFieldChangeOutput('command_line', 'v1', 'v2')], $output->changes);
    }

    #[DataProvider('provideActionsWithoutChanges')]
    public function testItDoesNotReadTheHistoryOfALogThatListsNoChange(ActionEnum $action): void
    {
        $this->log(ActionEnum::Add, ['command_line' => 'v1'], 1000);
        $withoutChanges = $this->log($action, ['command_line' => 'v2'], 2000);

        self::assertSame([], $this->provide($withoutChanges->id()->value)->changes);
        self::assertSame([], $this->repository->requestedHistories);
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

    public function testItRejectsAnUnknownLog(): void
    {
        $this->expectException(ActivityLogNotFoundException::class);
        $this->expectExceptionMessage('Activity log not found');

        $this->provide(1);
    }

    /**
     * @param array<string, string> $details
     */
    private function log(ActionEnum $action, array $details, int $timestamp): ActivityLog
    {
        $log = new ActivityLog(
            id: null,
            action: $action,
            actor: null,
            target: new Target(new TargetId(10), new TargetName('command'), TargetTypeEnum::Command),
            details: $details,
            performedAt: new \DateTimeImmutable("@{$timestamp}"),
        );
        $this->repository->add($log);

        return $log;
    }

    private function provide(int $id): ActivityLogChangesOutput
    {
        $provider = new GetActivityLogChangesProvider(
            $this->repository,
            new ChangeHistoryBuilder(new MaskedFieldPolicy()),
            $this->pageRepository,
            new ConfigurationUrlGenerator(),
        );

        return $provider->provide(new Get(), ['id' => $id]);
    }
}
