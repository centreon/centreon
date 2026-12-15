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

namespace Tests\App\MonitoringConfiguration\Application\Service;

use App\MonitoringConfiguration\Application\Service\GraphCurveDefaultSwitcher;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeGraphCurveRepository;

final class GraphCurveDefaultSwitcherTest extends TestCase
{
    private FakeGraphCurveRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new FakeGraphCurveRepository();
        $this->repository->store($this->curve(1, isDefault: true));
        $this->repository->store($this->curve(2, isDefault: false));
        // older data may hold several defaults
        $this->repository->store($this->curve(3, isDefault: true));
    }

    public function testItWithdrawsEveryCurrentDefault(): void
    {
        (new GraphCurveDefaultSwitcher($this->repository))->withdrawCurrentDefaults();

        self::assertFalse($this->repository->curves[1]->isDefault);
        self::assertFalse($this->repository->curves[3]->isDefault);
        self::assertSame([1, 3], $this->repository->updatedIds);
        self::assertSame(1, $this->repository->defaultLocks);
    }

    public function testItLeavesTheNewDefaultAsItIs(): void
    {
        (new GraphCurveDefaultSwitcher($this->repository))->withdrawCurrentDefaults(new GraphCurveId(3));

        self::assertFalse($this->repository->curves[1]->isDefault);
        self::assertTrue($this->repository->curves[3]->isDefault);
        self::assertSame([1], $this->repository->updatedIds);
    }

    private function curve(int $id, bool $isDefault): GraphCurve
    {
        return new GraphCurve(new GraphCurveId($id), new GraphCurveName("curve {$id}"), new GraphCurveMetricName("metric_{$id}"), isDefault: $isDefault);
    }
}
