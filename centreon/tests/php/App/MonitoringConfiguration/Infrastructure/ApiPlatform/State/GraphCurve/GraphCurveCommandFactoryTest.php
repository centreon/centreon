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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve;

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveColorModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\LegendValues;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\CreateGraphCurveInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveLegendValuesInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveServiceInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\PatchGraphCurveInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve\GraphCurveCommandFactory;
use App\Shared\Domain\NoValue;
use App\Shared\Infrastructure\ApiPlatform\RequestPayload;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class GraphCurveCommandFactoryTest extends TestCase
{
    public function testACreationTrimsTheTextsAndReadsABlankOneAsNull(): void
    {
        $command = (new GraphCurveCommandFactory())->create(new CreateGraphCurveInput(
            name: ' rta ',
            metricName: " rta*\t",
            service: new GraphCurveServiceInput(10, 20),
            legend: '  ',
            colorMode: CurveColorModeEnum::Manual,
            lineColor: '#FF0000',
            isFilled: true,
            areaColor: '#00ff00',
            transparency: 5,
            isInverted: true,
            isStacked: true,
            order: 3,
            legendValues: new GraphCurveLegendValuesInput(true, false, true),
            roundMinMax: true,
            isDefault: true,
            comment: " \n",
        ), TestActingUsers::restricted(7));

        self::assertSame(7, $command->actor->userId->value);
        self::assertSame('rta', $command->name->value);
        self::assertSame('rta*', $command->metricName->value);
        self::assertSame([10, 20], [$command->service?->hostId->value, $command->service?->serviceId->value]);
        self::assertNull($command->legend);
        self::assertSame(CurveColorModeEnum::Manual, $command->colorMode);
        self::assertSame('#FF0000', $command->lineColor?->value);
        self::assertTrue($command->isFilled);
        self::assertSame('#00ff00', $command->areaColor?->value);
        self::assertSame(5, $command->transparency->value);
        self::assertTrue($command->isInverted);
        self::assertTrue($command->isStacked);
        self::assertSame(3, $command->order?->value);
        self::assertEquals(new LegendValues(true, false, true), $command->legendValues);
        self::assertTrue($command->roundMinMax);
        self::assertTrue($command->isDefault);
        self::assertNull($command->comment);
    }

    public function testACreationTakesTheDefaultLegendValues(): void
    {
        $command = (new GraphCurveCommandFactory())->create(new CreateGraphCurveInput(name: 'rta', metricName: 'rta'), TestActingUsers::unrestricted());

        self::assertNull($command->service);
        self::assertSame(CurveColorModeEnum::Random, $command->colorMode);
        self::assertEquals(LegendValues::default(), $command->legendValues);
        self::assertSame(80, $command->transparency->value);
    }

    public function testAKeyLeftOutLeavesTheSettingAsItIs(): void
    {
        $command = (new GraphCurveCommandFactory())->patch(new GraphCurveId(3), TestActingUsers::unrestricted(), new PatchGraphCurveInput(), $this->payload([]));

        self::assertSame(3, $command->id->value);
        foreach (['name', 'metricName', 'service', 'legend', 'colorMode', 'lineColor', 'isFilled', 'areaColor', 'transparency', 'isInverted', 'isStacked', 'order', 'legendValues', 'roundMinMax', 'isDefault', 'comment'] as $property) {
            self::assertInstanceOf(NoValue::class, $command->{$property}, $property);
        }
    }

    public function testAKeySentAsNullClearsTheSetting(): void
    {
        $command = (new GraphCurveCommandFactory())->patch(
            new GraphCurveId(3),
            TestActingUsers::unrestricted(),
            new PatchGraphCurveInput(),
            $this->payload(['service' => null, 'legend' => null, 'line_color' => null, 'area_color' => null, 'order' => null, 'comment' => null]),
        );

        foreach (['service', 'legend', 'lineColor', 'areaColor', 'order', 'comment'] as $property) {
            self::assertNull($command->{$property}, $property);
        }
        self::assertInstanceOf(NoValue::class, $command->name);
    }

    public function testEverySentKeyReachesTheCommand(): void
    {
        $command = (new GraphCurveCommandFactory())->patch(
            new GraphCurveId(3),
            TestActingUsers::unrestricted(),
            new PatchGraphCurveInput(
                name: ' rta ',
                metricName: 'rta*',
                service: new GraphCurveServiceInput(10, 20),
                legend: ' Round trip ',
                colorMode: CurveColorModeEnum::Manual,
                lineColor: '#FF0000',
                isFilled: true,
                areaColor: '#00FF00',
                transparency: 5,
                isInverted: true,
                isStacked: true,
                order: 3,
                legendValues: new GraphCurveLegendValuesInput(true, true, true),
                roundMinMax: true,
                isDefault: true,
                comment: 'note',
            ),
            $this->payload(array_fill_keys(['name', 'metric_name', 'service', 'legend', 'color_mode', 'line_color', 'is_filled', 'area_color', 'transparency', 'is_inverted', 'is_stacked', 'order', 'legend_values', 'round_min_max', 'is_default', 'comment'], 'sent')),
        );

        self::assertSame('rta', $command->name instanceof NoValue ? null : $command->name->value);
        self::assertSame('Round trip', $command->legend instanceof NoValue ? null : $command->legend?->value);
        self::assertSame(CurveColorModeEnum::Manual, $command->colorMode);
        self::assertSame(5, $command->transparency instanceof NoValue ? null : $command->transparency->value);
        self::assertEquals(new LegendValues(true, true, true), $command->legendValues);
        self::assertTrue($command->isDefault);
        self::assertSame('note', $command->comment instanceof NoValue ? null : $command->comment?->value);
        foreach (['metricName', 'service', 'lineColor', 'areaColor', 'order'] as $property) {
            self::assertNotInstanceOf(NoValue::class, $command->{$property}, $property);
            self::assertNotNull($command->{$property}, $property);
        }
        foreach (['isFilled', 'isInverted', 'isStacked', 'roundMinMax'] as $property) {
            self::assertTrue($command->{$property}, $property);
        }
    }

    /**
     * @param array<string, mixed> $body
     */
    private function payload(array $body): RequestPayload
    {
        $content = json_encode($body === [] ? new \stdClass() : $body, JSON_THROW_ON_ERROR);

        return RequestPayload::fromRequest(Request::create('/', Request::METHOD_PATCH, content: $content, server: ['CONTENT_TYPE' => 'application/json']));
    }
}
