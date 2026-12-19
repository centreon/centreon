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

namespace Tests\App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Application\Command\DuplicateGraphCurvesCommand;
use App\MonitoringConfiguration\Application\Command\DuplicateGraphCurvesCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeGraphCurveRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class DuplicateGraphCurvesCommandHandlerTest extends TestCase
{
    private FakeGraphCurveRepository $repository;

    private DuplicateGraphCurvesCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = new FakeGraphCurveRepository();
        $this->repository->store(new GraphCurve(new GraphCurveId(1), new GraphCurveName('Default'), new GraphCurveMetricName('Default'), isDefault: true));
        $this->repository->store(new GraphCurve(new GraphCurveId(2), new GraphCurveName('rta'), new GraphCurveMetricName('rta')));

        $this->handler = new DuplicateGraphCurvesCommandHandler($this->repository);
    }

    public function testEachCopyTakesTheFirstFreeSuffixOfItsScope(): void
    {
        $this->repository->store(new GraphCurve(new GraphCurveId(3), new GraphCurveName('rta_1'), new GraphCurveMetricName('rta_other')));
        // taken in another scope only: free in the global one
        $this->repository->store(new GraphCurve(new GraphCurveId(4), new GraphCurveName('rta_2'), new GraphCurveMetricName('rta'), service: new HostServicePair(new HostId(10), new ServiceId(20))));

        $result = ($this->handler)($this->command([2], 3));

        self::assertSame(['rta_2', 'rta_3', 'rta_4'], array_map(static fn (GraphCurve $copy): string => $copy->name->value, $result->copies->toArray()));
        foreach ($result->copies as $copy) {
            self::assertSame(2, $this->repository->copiedFrom[$copy->id()->value]);
            self::assertSame('rta', $copy->metricName->value, 'a copy keeps the metric of its original');
            self::assertTrue($copy->isGlobal());
        }
        self::assertSame([], $result->missingIds);
        self::assertSame([], $result->nameTooLongIds);
    }

    public function testACopyOfTheDefaultCurveIsNotTheDefault(): void
    {
        $result = ($this->handler)($this->command([1], 1));

        self::assertCount(1, $result->copies);
        self::assertFalse($result->copies->toArray()[0]->isDefault);
        self::assertTrue($this->repository->curves[1]->isDefault);
    }

    public function testItReportsTheUnknownCurvesAndCopiesTheOthers(): void
    {
        $result = ($this->handler)($this->command([99, 2, 2], 1));

        self::assertSame(['rta_1'], array_map(static fn (GraphCurve $copy): string => $copy->name->value, $result->copies->toArray()));
        self::assertSame([99], $result->missingIds);
    }

    public function testACurveDeletedOnceReadIsReportedAsUnknownAndTheOthersAreCopied(): void
    {
        $this->repository->store(new GraphCurve(new GraphCurveId(3), new GraphCurveName('pl'), new GraphCurveMetricName('pl')));
        $this->repository->beforeAddCopy = function (GraphCurveId $originalId): void {
            if ($originalId->value === 2) {
                unset($this->repository->curves[2]);
            }
        };

        $result = ($this->handler)($this->command([2, 3], 1));

        self::assertSame([2], $result->missingIds);
        self::assertSame(['pl_1'], array_map(static fn (GraphCurve $copy): string => $copy->name->value, $result->copies->toArray()));
    }

    public function testACurveWhoseCopyNameWouldBeTooLongIsNotCopied(): void
    {
        $this->repository->store(new GraphCurve(new GraphCurveId(5), new GraphCurveName(str_repeat('a', GraphCurveName::MAX_LENGTH - 1)), new GraphCurveMetricName('long')));

        $result = ($this->handler)($this->command([5, 2], 1));

        self::assertSame([5], $result->nameTooLongIds);
        self::assertCount(1, $result->copies);
        self::assertCount(4, $this->repository->curves);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidCopyCounts(): iterable
    {
        yield 'none' => [0];

        yield 'too many' => [DuplicateGraphCurvesCommand::MAX_COPIES + 1];
    }

    #[DataProvider('invalidCopyCounts')]
    public function testTheNumberOfCopiesIsBounded(int $copies): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->command([2], $copies);
    }

    /**
     * @param list<int> $ids
     */
    private function command(array $ids, int $copies): DuplicateGraphCurvesCommand
    {
        return new DuplicateGraphCurvesCommand(
            new Collection(array_map(static fn (int $id): GraphCurveId => new GraphCurveId($id), $ids), GraphCurveId::class),
            $copies,
            TestActingUsers::unrestricted(),
        );
    }
}
