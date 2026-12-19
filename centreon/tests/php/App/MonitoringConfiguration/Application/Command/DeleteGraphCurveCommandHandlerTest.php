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

use App\MonitoringConfiguration\Application\Command\DeleteGraphCurveCommand;
use App\MonitoringConfiguration\Application\Command\DeleteGraphCurveCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Domain\Exception\DefaultGraphCurveCanNotBeDeletedException;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveNotFoundException;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeGraphCurveRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class DeleteGraphCurveCommandHandlerTest extends TestCase
{
    private FakeGraphCurveRepository $repository;

    private DeleteGraphCurveCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = new FakeGraphCurveRepository();
        $this->repository->store(new GraphCurve(new GraphCurveId(1), new GraphCurveName('Default'), new GraphCurveMetricName('Default'), isDefault: true));
        $this->repository->store(new GraphCurve(new GraphCurveId(2), new GraphCurveName('rta'), new GraphCurveMetricName('rta')));

        $this->handler = new DeleteGraphCurveCommandHandler($this->repository);
    }

    public function testItDeletesACurve(): void
    {
        ($this->handler)(new DeleteGraphCurveCommand(new GraphCurveId(2), TestActingUsers::unrestricted()));

        self::assertSame([1], array_keys($this->repository->curves));
    }

    public function testTheDefaultCurveCannotBeDeleted(): void
    {
        try {
            ($this->handler)(new DeleteGraphCurveCommand(new GraphCurveId(1), TestActingUsers::unrestricted()));
            self::fail('The default curve cannot be deleted.');
        } catch (DefaultGraphCurveCanNotBeDeletedException $exception) {
            self::assertSame(['id' => 1], $exception->criteria);
        }

        self::assertCount(2, $this->repository->curves);
    }

    public function testACurveDeletedOnceReadIsNotFound(): void
    {
        $this->repository->beforeDelete = function (GraphCurve $curve): void {
            unset($this->repository->curves[$curve->id()->value]);
        };

        $this->expectException(GraphCurveNotFoundException::class);

        ($this->handler)(new DeleteGraphCurveCommand(new GraphCurveId(2), TestActingUsers::unrestricted()));
    }

    public function testACurveMadeTheDefaultOnceReadIsNotDeleted(): void
    {
        $this->repository->beforeDelete = function (GraphCurve $curve): void {
            $this->repository->makeDefault($curve->id());
        };

        try {
            ($this->handler)(new DeleteGraphCurveCommand(new GraphCurveId(2), TestActingUsers::unrestricted()));
            self::fail('The default curve cannot be deleted.');
        } catch (DefaultGraphCurveCanNotBeDeletedException $exception) {
            self::assertSame(['id' => 2], $exception->criteria);
        }

        self::assertTrue($this->repository->curves[2]->isDefault);
    }

    public function testAnUnknownCurveIsNotFound(): void
    {
        $this->expectException(GraphCurveNotFoundException::class);

        ($this->handler)(new DeleteGraphCurveCommand(new GraphCurveId(99), TestActingUsers::unrestricted()));
    }
}
