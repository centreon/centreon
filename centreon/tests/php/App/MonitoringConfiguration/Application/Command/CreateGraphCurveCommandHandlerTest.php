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

use App\MonitoringConfiguration\Application\Command\CreateGraphCurveCommand;
use App\MonitoringConfiguration\Application\Command\CreateGraphCurveCommandHandler;
use App\MonitoringConfiguration\Application\Service\GraphCurveServiceChecker;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveColorModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveOrder;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveLegend;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\HexColor;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\LegendValues;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\Transparency;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Service\Service;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceName;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveLineColorRequiredException;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveServiceNotFoundException;
use App\Security\Domain\Aggregate\ActingUser;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeGraphCurveRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class CreateGraphCurveCommandHandlerTest extends TestCase
{
    private FakeGraphCurveRepository $repository;

    private FakeServiceRepository $services;

    private CreateGraphCurveCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = new FakeGraphCurveRepository();
        $this->repository->store(new GraphCurve(new GraphCurveId(1), new GraphCurveName('Default'), new GraphCurveMetricName('Default'), isDefault: true));

        $this->services = new FakeServiceRepository();
        $this->services->services[20] = new Service(new ServiceId(20), new ServiceName('ping'), new HostId(10), true, null);
        $this->handler = new CreateGraphCurveCommandHandler(
            $this->repository,
            new GraphCurveServiceChecker($this->services),
        );
    }

    public function testItCreatesACurveWithEverySetting(): void
    {
        $curve = ($this->handler)($this->command(
            service: $this->pair(10, 20),
            legend: new GraphCurveLegend('Round trip'),
            colorMode: CurveColorModeEnum::Manual,
            lineColor: new HexColor('#FF0000'),
            isFilled: true,
            transparency: new Transparency(30),
            isInverted: true,
            isStacked: true,
            order: new CurveOrder(2),
            legendValues: new LegendValues(true, true, false),
            roundMinMax: true,
            comment: new GraphCurveComment('note'),
        ));

        self::assertSame($curve, $this->repository->getById($curve->id()));
        self::assertSame('rta', $curve->name->value);
        self::assertSame(20, $curve->service?->serviceId->value);
        self::assertSame('Round trip', $curve->legend?->value);
        self::assertSame('#FF0000', $curve->lineColor->color?->value);
        self::assertNull($curve->areaColor, 'a filled area without colour keeps none of its own');
        self::assertSame('#FF0000', $curve->drawnAreaColor()?->value, 'the graphs fill it with the line colour');
        self::assertSame(30, $curve->transparency->value);
        self::assertSame(2, $curve->order?->value);
        self::assertTrue($curve->legendValues->minimum);
        self::assertTrue($curve->roundMinMax);
        self::assertFalse($curve->isDefault);
        self::assertSame('note', $curve->comment?->value);
        self::assertSame(0, $this->repository->defaultChanges, 'the default curve is left alone');
    }

    public function testANewDefaultReplacesTheCurrentOne(): void
    {
        $curve = ($this->handler)($this->command(legend: new GraphCurveLegend('ignored'), isDefault: true));

        self::assertTrue($curve->isDefault);
        self::assertNull($curve->legend);
        self::assertFalse($this->repository->curves[1]->isDefault);
    }

    public function testAFilledAreaOfARandomLineIsLeftForTheGraphsToColour(): void
    {
        $curve = ($this->handler)($this->command(
            colorMode: CurveColorModeEnum::Random,
            lineColor: new HexColor('#FF0000'),
            isFilled: true,
        ));

        self::assertSame('#FF0000', $curve->lineColor->color?->value, 'the manual colour is kept for a switch back');
        self::assertNull($curve->drawnAreaColor());
    }

    public function testAServiceTheActorCannotSeeIsRejected(): void
    {
        $this->services->hiddenPairs = [['hostId' => 10, 'serviceId' => 20]];

        $this->expectException(GraphCurveServiceNotFoundException::class);

        ($this->handler)($this->command(service: $this->pair(10, 20), actor: TestActingUsers::restricted(7)));
    }

    public function testAServiceOfAnotherHostIsRejected(): void
    {
        $this->expectException(GraphCurveServiceNotFoundException::class);

        ($this->handler)($this->command(service: $this->pair(11, 20)));
    }

    public function testAManualLineNeedsAColour(): void
    {
        $this->expectException(GraphCurveLineColorRequiredException::class);

        ($this->handler)($this->command(colorMode: CurveColorModeEnum::Manual));
    }

    public function testANameTakenInTheSameScopeIsRejected(): void
    {
        ($this->handler)($this->command(name: 'rta', metricName: 'rta'));

        try {
            ($this->handler)($this->command(name: 'RTA', metricName: 'pl'));
            self::fail('The name is taken.');
        } catch (GraphCurveAlreadyExistsException $exception) {
            self::assertSame(['name' => 'RTA'], $exception->criteria);
        }
    }

    public function testAMetricStyledInTheSameScopeIsRejected(): void
    {
        ($this->handler)($this->command(name: 'rta', metricName: 'rta'));

        try {
            ($this->handler)($this->command(name: 'other', metricName: 'RTA'));
            self::fail('The metric is already styled.');
        } catch (GraphCurveAlreadyExistsException $exception) {
            self::assertSame(['metricName' => 'RTA'], $exception->criteria);
        }
    }

    public function testTheSameNameAndMetricAreFreeInAnotherScope(): void
    {
        ($this->handler)($this->command(name: 'rta', metricName: 'rta'));

        $scoped = ($this->handler)($this->command(name: 'rta', metricName: 'rta', service: $this->pair(10, 20)));

        self::assertSame(20, $scoped->service?->serviceId->value);
        self::assertCount(3, $this->repository->curves);
    }

    private function command(
        string $name = 'rta',
        string $metricName = 'rta',
        ?HostServicePair $service = null,
        ?GraphCurveLegend $legend = null,
        CurveColorModeEnum $colorMode = CurveColorModeEnum::Random,
        ?HexColor $lineColor = null,
        bool $isFilled = false,
        Transparency $transparency = new Transparency(80),
        bool $isInverted = false,
        bool $isStacked = false,
        ?CurveOrder $order = null,
        LegendValues $legendValues = new LegendValues(false, false, true),
        bool $roundMinMax = false,
        bool $isDefault = false,
        ?GraphCurveComment $comment = null,
        ?ActingUser $actor = null,
    ): CreateGraphCurveCommand {
        return new CreateGraphCurveCommand(
            actor: $actor ?? TestActingUsers::unrestricted(),
            name: new GraphCurveName($name),
            metricName: new GraphCurveMetricName($metricName),
            service: $service,
            legend: $legend,
            colorMode: $colorMode,
            lineColor: $lineColor,
            isFilled: $isFilled,
            areaColor: null,
            transparency: $transparency,
            isInverted: $isInverted,
            isStacked: $isStacked,
            order: $order,
            legendValues: $legendValues,
            roundMinMax: $roundMinMax,
            isDefault: $isDefault,
            comment: $comment,
        );
    }

    private function pair(int $hostId, int $serviceId): HostServicePair
    {
        return new HostServicePair(new HostId($hostId), new ServiceId($serviceId));
    }
}
