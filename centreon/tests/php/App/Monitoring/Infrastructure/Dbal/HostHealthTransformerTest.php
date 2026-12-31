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

namespace Tests\App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\HostGroupHealth\HostColorEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\HostStatusEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\ProblemCount;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblemStatusEnum;
use App\Monitoring\Infrastructure\Dbal\HostHealthTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type HostHealthRowTypeAlias from HostHealthTransformer
 */
final class HostHealthTransformerTest extends TestCase
{
    public function testItBuildsTheHostWithItsCountsAndProblems(): void
    {
        $problem = new ServiceProblem('Disk', ServiceProblemStatusEnum::Critical, false, false);

        $host = (new HostHealthTransformer())->transform(['row' => $this->row(), 'problems' => [$problem]]);

        self::assertSame(12, $host->hostId->value);
        self::assertSame('web-01', $host->name);
        self::assertSame(HostStatusEnum::Down, $host->status);
        self::assertTrue($host->isAcknowledged);
        self::assertFalse($host->isInDowntime);
        self::assertEquals(
            new ServiceCounts(
                okCount: 30,
                pending: 1,
                warning: new ProblemCount(unhandled: 2, handled: 3),
                critical: new ProblemCount(unhandled: 4, handled: 5),
                unknown: new ProblemCount(unhandled: 6, handled: 7),
            ),
            $host->services,
        );
        self::assertSame([$problem], $host->problems->toArray());
    }

    /**
     * The counts and the problems are two reads: a problem that ended in between may still be listed, so the list is cut to the count.
     */
    public function testItCutsTheProblemsListedToTheProblemsCounted(): void
    {
        $listed = [
            new ServiceProblem('Disk', ServiceProblemStatusEnum::Critical, false, false),
            new ServiceProblem('Cpu', ServiceProblemStatusEnum::Warning, false, false),
        ];
        $row = [
            ...$this->row(),
            'warning_unhandled' => 0,
            'warning_handled' => 0,
            'critical_unhandled' => 1,
            'critical_handled' => 0,
            'unknown_unhandled' => 0,
            'unknown_handled' => 0,
            'affected_services' => 1,
        ];

        $host = (new HostHealthTransformer())->transform(['row' => $row, 'problems' => $listed]);

        self::assertSame([$listed[0]], $host->problems->toArray());
    }

    public function testItListsNoProblemWhenNoneIsCountedAnyMore(): void
    {
        $row = [
            ...$this->row(),
            'warning_unhandled' => 0,
            'warning_handled' => 0,
            'critical_unhandled' => 0,
            'critical_handled' => 0,
            'unknown_unhandled' => 0,
            'unknown_handled' => 0,
            'severity' => 0,
            'affected_services' => 0,
        ];

        $host = (new HostHealthTransformer())->transform([
            'row' => $row,
            'problems' => [new ServiceProblem('Disk', ServiceProblemStatusEnum::Critical, false, false)],
        ]);

        self::assertCount(0, $host->problems);
    }

    #[DataProvider('statuses')]
    public function testItMapsTheStoredHostStatus(int|string|null $stored, HostStatusEnum $status): void
    {
        $host = (new HostHealthTransformer())->transform(['row' => [...$this->row(), 'status' => $stored], 'problems' => []]);

        self::assertSame($status, $host->status);
    }

    /**
     * @return iterable<string, array{int|string|null, HostStatusEnum}>
     */
    public static function statuses(): iterable
    {
        yield 'up' => [0, HostStatusEnum::Up];

        yield 'down' => ['1', HostStatusEnum::Down];

        yield 'unreachable' => [2, HostStatusEnum::Unreachable];

        yield 'pending' => [4, HostStatusEnum::Pending];

        yield 'never checked' => [null, HostStatusEnum::Pending];
    }

    #[DataProvider('colors')]
    public function testItMapsTheColourRank(int|string $rank, HostColorEnum $color): void
    {
        $host = (new HostHealthTransformer())->transform(['row' => [...$this->row(), 'severity' => $rank], 'problems' => []]);

        self::assertSame($color, $host->color);
    }

    /**
     * @return iterable<string, array{int|string, HostColorEnum}>
     */
    public static function colors(): iterable
    {
        yield 'critical' => ['4', HostColorEnum::Critical];

        yield 'warning' => [3, HostColorEnum::Warning];

        yield 'unknown' => [2, HostColorEnum::Unknown];

        yield 'pending' => [1, HostColorEnum::Pending];

        yield 'ok' => [0, HostColorEnum::Ok];
    }

    public function testItTellsAHostDownAndTheServicesInItsColour(): void
    {
        $host = (new HostHealthTransformer())->transform(['row' => [...$this->row(), 'is_host_down' => '1'], 'problems' => []]);

        self::assertTrue($host->isHostDown);
        self::assertSame(12, $host->affectedServices);
    }

    public function testItTellsAHostOnAStoppedPoller(): void
    {
        self::assertTrue((new HostHealthTransformer())->transform(['row' => $this->row(), 'problems' => []])->isPollerRunning);
        self::assertFalse((new HostHealthTransformer())->transform(['row' => [...$this->row(), 'poller_running' => 0], 'problems' => []])->isPollerRunning);
    }

    public function testItRefusesAnUnknownColourRank(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        (new HostHealthTransformer())->transform(['row' => [...$this->row(), 'severity' => 5], 'problems' => []]);
    }

    public function testItRefusesAnUnknownHostStatus(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        (new HostHealthTransformer())->transform(['row' => [...$this->row(), 'status' => 3], 'problems' => []]);
    }

    /**
     * @return HostHealthRowTypeAlias
     */
    private function row(): array
    {
        return [
            'host_id' => '12',
            'name' => 'web-01',
            'status' => 1,
            'acknowledged' => '1',
            'in_downtime' => 0,
            'ok_count' => '30',
            'pending_count' => 1,
            'warning_unhandled' => '2',
            'warning_handled' => 3,
            'critical_unhandled' => '4',
            'critical_handled' => 5,
            'unknown_unhandled' => '6',
            'unknown_handled' => 7,
            'severity' => '4',
            'is_host_down' => 0,
            'affected_services' => '12',
            'poller_running' => '1',
        ];
    }
}
