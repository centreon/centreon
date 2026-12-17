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

use App\MonitoringConfiguration\Application\Command\PatchGraphCurveCommand;
use App\MonitoringConfiguration\Application\Command\PatchGraphCurveCommandHandler;
use App\MonitoringConfiguration\Application\Service\GraphCurveServiceChecker;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveColorModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveLineColor;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveLegend;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\HexColor;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\Transparency;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Service\Service;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceName;
use App\MonitoringConfiguration\Domain\Exception\DefaultGraphCurveRequiredException;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveLineColorRequiredException;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveServiceNotFoundException;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeGraphCurveRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class PatchGraphCurveCommandHandlerTest extends TestCase
{
    private const DEFAULT_ID = 1;
    private const CURVE_ID = 2;

    private FakeGraphCurveRepository $repository;

    private FakeServiceRepository $services;

    private PatchGraphCurveCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = new FakeGraphCurveRepository();
        $this->repository->store(new GraphCurve(new GraphCurveId(self::DEFAULT_ID), new GraphCurveName('Default'), new GraphCurveMetricName('Default'), isDefault: true));
        $this->repository->store(new GraphCurve(
            id: new GraphCurveId(self::CURVE_ID),
            name: new GraphCurveName('rta'),
            metricName: new GraphCurveMetricName('rta'),
            legend: new GraphCurveLegend('Round trip'),
            lineColor: CurveLineColor::manual(new HexColor('#FF0000')),
            comment: new GraphCurveComment('note'),
        ));
        $this->services = new FakeServiceRepository();
        $this->services->services[20] = new Service(new ServiceId(20), new ServiceName('ping'), new HostId(10), true, null);
        $this->handler = new PatchGraphCurveCommandHandler(
            $this->repository,
            new GraphCurveServiceChecker($this->services),
        );
    }

    public function testAnUnknownCurveIsNotFound(): void
    {
        $this->expectException(GraphCurveNotFoundException::class);

        ($this->handler)(new PatchGraphCurveCommand(new GraphCurveId(99), TestActingUsers::unrestricted()));
    }

    public function testItChangesOnlyWhatIsProvided(): void
    {
        $curve = ($this->handler)(new PatchGraphCurveCommand(
            id: new GraphCurveId(self::CURVE_ID),
            actor: TestActingUsers::unrestricted(),
            legend: null,
            transparency: new Transparency(5),
            isStacked: true,
        ));

        self::assertEquals($curve, $this->repository->curves[self::CURVE_ID]);
        self::assertSame('rta', $curve->name->value);
        self::assertNull($curve->legend);
        self::assertSame(5, $curve->transparency->value);
        self::assertTrue($curve->isStacked);
        self::assertSame('#FF0000', $curve->lineColor->color?->value);
        self::assertSame('note', $curve->comment?->value);
        self::assertSame(0, $this->repository->defaultChanges);
    }

    public function testMovingTheCurveToAServiceChecksItsAccess(): void
    {
        $this->services->hiddenPairs = [['hostId' => 10, 'serviceId' => 20]];

        $this->expectException(GraphCurveServiceNotFoundException::class);

        ($this->handler)(new PatchGraphCurveCommand(
            id: new GraphCurveId(self::CURVE_ID),
            actor: TestActingUsers::restricted(7),
            service: $this->pair(10, 20),
        ));
    }

    public function testKeepingTheServiceDoesNotCheckItAgain(): void
    {
        $this->repository->store($this->repository->curves[self::CURVE_ID]->with(service: $this->pair(10, 20)));
        $this->services->hiddenPairs = [['hostId' => 10, 'serviceId' => 20]];

        $curve = ($this->handler)(new PatchGraphCurveCommand(
            id: new GraphCurveId(self::CURVE_ID),
            actor: TestActingUsers::restricted(7),
            service: $this->pair(10, 20),
            name: new GraphCurveName('rta on ping'),
        ));

        self::assertSame('rta on ping', $curve->name->value);
    }

    public function testMakingTheCurveGlobalIsAlwaysAllowed(): void
    {
        $this->repository->store($this->repository->curves[self::CURVE_ID]->with(service: $this->pair(10, 20)));

        $curve = ($this->handler)(new PatchGraphCurveCommand(id: new GraphCurveId(self::CURVE_ID), actor: TestActingUsers::restricted(7), service: null));

        self::assertTrue($curve->isGlobal());
    }

    public function testAManualModeWithoutColourIsRejected(): void
    {
        $this->repository->store($this->repository->curves[self::CURVE_ID]->with(lineColor: CurveLineColor::random()));

        $this->expectException(GraphCurveLineColorRequiredException::class);

        ($this->handler)(new PatchGraphCurveCommand(
            id: new GraphCurveId(self::CURVE_ID),
            actor: TestActingUsers::unrestricted(),
            colorMode: CurveColorModeEnum::Manual,
        ));
    }

    public function testClearingTheColourOfAManualLineIsRejected(): void
    {
        $this->expectException(GraphCurveLineColorRequiredException::class);

        ($this->handler)(new PatchGraphCurveCommand(id: new GraphCurveId(self::CURVE_ID), actor: TestActingUsers::unrestricted(), lineColor: null));
    }

    public function testARandomLineKeepsItsLastColour(): void
    {
        $curve = ($this->handler)(new PatchGraphCurveCommand(
            id: new GraphCurveId(self::CURVE_ID),
            actor: TestActingUsers::unrestricted(),
            colorMode: CurveColorModeEnum::Random,
        ));

        self::assertSame(CurveColorModeEnum::Random, $curve->lineColor->mode);
        self::assertSame('#FF0000', $curve->lineColor->color?->value);
    }

    public function testTheDefaultCurveCannotBeUnsetByItself(): void
    {
        try {
            ($this->handler)(new PatchGraphCurveCommand(id: new GraphCurveId(self::DEFAULT_ID), actor: TestActingUsers::unrestricted(), isDefault: false));
            self::fail('The default curve cannot be unset.');
        } catch (DefaultGraphCurveRequiredException $exception) {
            self::assertSame(['isDefault' => self::DEFAULT_ID], $exception->criteria);
        }

        self::assertTrue($this->repository->curves[self::DEFAULT_ID]->isDefault);
    }

    public function testConfirmingTheDefaultsChangesNothing(): void
    {
        ($this->handler)(new PatchGraphCurveCommand(id: new GraphCurveId(self::DEFAULT_ID), actor: TestActingUsers::unrestricted(), isDefault: true));
        ($this->handler)(new PatchGraphCurveCommand(id: new GraphCurveId(self::CURVE_ID), actor: TestActingUsers::unrestricted(), isDefault: false));

        self::assertTrue($this->repository->curves[self::DEFAULT_ID]->isDefault);
        self::assertFalse($this->repository->curves[self::CURVE_ID]->isDefault);
        self::assertSame(0, $this->repository->defaultChanges);
    }

    public function testMakingACurveTheDefaultWithdrawsThePreviousOne(): void
    {
        $curve = ($this->handler)(new PatchGraphCurveCommand(id: new GraphCurveId(self::CURVE_ID), actor: TestActingUsers::unrestricted(), isDefault: true));

        self::assertTrue($curve->isDefault);
        self::assertNull($curve->legend);
        self::assertFalse($this->repository->curves[self::DEFAULT_ID]->isDefault);
        self::assertSame(1, $this->repository->defaultChanges);
    }

    public function testTheDefaultChangesBeforeTheCurveIsWritten(): void
    {
        ($this->handler)(new PatchGraphCurveCommand(
            id: new GraphCurveId(self::CURVE_ID),
            actor: TestActingUsers::unrestricted(),
            isDefault: true,
            comment: null,
        ));

        self::assertSame(['makeDefault ' . self::CURVE_ID, 'update ' . self::CURVE_ID], $this->repository->writes);
    }

    public function testAnEditWithoutTheDefaultFlagLeavesItAsStored(): void
    {
        // the curve opened as the default has lost it since
        $this->repository->makeDefault(new GraphCurveId(self::CURVE_ID));
        $this->repository->defaultChanges = 0;

        $previous = ($this->handler)(new PatchGraphCurveCommand(
            id: new GraphCurveId(self::DEFAULT_ID),
            actor: TestActingUsers::unrestricted(),
            comment: new GraphCurveComment('edited'),
        ));

        self::assertFalse($previous->isDefault);
        self::assertSame('edited', $previous->comment?->value);
        self::assertTrue($this->repository->curves[self::CURVE_ID]->isDefault);
        self::assertSame(0, $this->repository->defaultChanges);
    }

    public function testAnEditReadsBackADefaultMadeSinceTheCurveWasRead(): void
    {
        $this->repository->makeDefault(new GraphCurveId(self::CURVE_ID));

        $curve = ($this->handler)(new PatchGraphCurveCommand(
            id: new GraphCurveId(self::CURVE_ID),
            actor: TestActingUsers::unrestricted(),
            legend: new GraphCurveLegend('Ignored'),
        ));

        self::assertTrue($curve->isDefault);
        self::assertNull($curve->legend);
    }

    public function testSwitchingToARandomLineKeepsTheManualColourForTheWayBack(): void
    {
        ($this->handler)(new PatchGraphCurveCommand(
            id: new GraphCurveId(self::CURVE_ID),
            actor: TestActingUsers::unrestricted(),
            colorMode: CurveColorModeEnum::Random,
            isFilled: true,
        ));
        self::assertNull($this->repository->curves[self::CURVE_ID]->areaColor, 'the graphs fill the area with the colour they pick');

        $curve = ($this->handler)(new PatchGraphCurveCommand(
            id: new GraphCurveId(self::CURVE_ID),
            actor: TestActingUsers::unrestricted(),
            colorMode: CurveColorModeEnum::Manual,
        ));

        self::assertTrue($curve->lineColor->isManual());
        self::assertSame('#FF0000', $curve->lineColor->color?->value);
    }

    public function testTheLegendOfTheDefaultCurveStaysEmpty(): void
    {
        $curve = ($this->handler)(new PatchGraphCurveCommand(
            id: new GraphCurveId(self::DEFAULT_ID),
            actor: TestActingUsers::unrestricted(),
            legend: new GraphCurveLegend('Ignored'),
        ));

        self::assertNull($curve->legend);
    }

    public function testRenamingToANameTakenInTheScopeIsRejected(): void
    {
        $this->expectException(GraphCurveAlreadyExistsException::class);

        ($this->handler)(new PatchGraphCurveCommand(id: new GraphCurveId(self::CURVE_ID), actor: TestActingUsers::unrestricted(), name: new GraphCurveName('DEFAULT')));
    }

    public function testChangingTheCaseOfItsOwnNameIsAllowed(): void
    {
        $curve = ($this->handler)(new PatchGraphCurveCommand(id: new GraphCurveId(self::CURVE_ID), actor: TestActingUsers::unrestricted(), name: new GraphCurveName('RTA')));

        self::assertSame('RTA', $curve->name->value);
    }

    public function testStylingAMetricStyledInTheScopeIsRejected(): void
    {
        $this->expectException(GraphCurveAlreadyExistsException::class);

        ($this->handler)(new PatchGraphCurveCommand(id: new GraphCurveId(self::CURVE_ID), actor: TestActingUsers::unrestricted(), metricName: new GraphCurveMetricName('default')));
    }

    public function testACopyThatKeepsTheMetricOfItsOriginalStaysEditable(): void
    {
        $copy = $this->repository->store($this->repository->curves[self::CURVE_ID]->duplicate(new GraphCurveName('rta_1')));

        $edited = ($this->handler)(new PatchGraphCurveCommand(
            id: $copy->id(),
            actor: TestActingUsers::unrestricted(),
            metricName: new GraphCurveMetricName('rta'),
            transparency: new Transparency(1),
        ));

        self::assertSame(1, $edited->transparency->value);
    }

    public function testMovingToAScopeWhereTheNameIsTakenIsRejected(): void
    {
        $this->repository->store(new GraphCurve(null, new GraphCurveName('rta'), new GraphCurveMetricName('other'), service: $this->pair(10, 20)));

        $this->expectException(GraphCurveAlreadyExistsException::class);

        ($this->handler)(new PatchGraphCurveCommand(id: new GraphCurveId(self::CURVE_ID), actor: TestActingUsers::unrestricted(), service: $this->pair(10, 20)));
    }

    private function pair(int $hostId, int $serviceId): HostServicePair
    {
        return new HostServicePair(new HostId($hostId), new ServiceId($serviceId));
    }
}
