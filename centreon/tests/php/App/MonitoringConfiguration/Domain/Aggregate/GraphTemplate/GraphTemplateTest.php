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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate;

use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateBaseEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateUsage;
use App\Shared\Domain\Exception\MissingIdException;
use PHPUnit\Framework\TestCase;

final class GraphTemplateTest extends TestCase
{
    public function testANewTemplateTakesTheDefaultsOfTheInstalledOnes(): void
    {
        $template = new GraphTemplate(null, new GraphTemplateName('Traffic'));

        self::assertSame(GraphTemplateBaseEnum::Decimal, $template->base);
        self::assertNull($template->minimumValue);
        self::assertFalse($template->isDefault);
        self::assertNull($template->comment);
    }

    public function testItRefusesAnInfiniteMinimumValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GraphTemplate(null, new GraphTemplateName('Traffic'), minimumValue: INF);
    }

    public function testWithReplacesOnlyTheProvidedSettings(): void
    {
        $template = $this->storage()->with(minimumValue: null, comment: new GraphTemplateComment('bytes'));

        self::assertSame(7, $template->id()->value);
        self::assertSame('Storage', $template->name->value);
        self::assertSame(GraphTemplateBaseEnum::Binary, $template->base);
        self::assertNull($template->minimumValue);
        self::assertTrue($template->isDefault);
        self::assertSame('bytes', $template->comment?->value);
    }

    public function testMakeDefaultKeepsEverySetting(): void
    {
        $template = (new GraphTemplate(new GraphTemplateId(3), new GraphTemplateName('CPU'), minimumValue: -1.5))->makeDefault();

        self::assertTrue($template->isDefault);
        self::assertSame(3, $template->id()->value);
        self::assertSame(-1.5, $template->minimumValue);
    }

    public function testACopyIsNeverTheDefaultAndHasNoIdYet(): void
    {
        $copy = $this->storage()->duplicate(new GraphTemplateName('Storage_1'));

        self::assertSame('Storage_1', $copy->name->value);
        self::assertSame(GraphTemplateBaseEnum::Binary, $copy->base);
        self::assertSame(0.0, $copy->minimumValue);
        self::assertSame('disks', $copy->comment?->value);
        self::assertFalse($copy->isDefault);
        $this->expectException(MissingIdException::class);
        $copy->id();
    }

    public function testTheCopyNameFollowsLegacy(): void
    {
        self::assertSame('Storage_2', GraphTemplateName::copyName(new GraphTemplateName('Storage'), 2));
    }

    public function testABlankCommentIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GraphTemplateComment(" \n ");
    }

    public function testTheCommentIsBoundedInBytes(): void
    {
        // 'é' takes two bytes
        self::assertSame(GraphTemplateComment::MAX_LENGTH, mb_strlen((new GraphTemplateComment(str_repeat('é', intdiv(GraphTemplateComment::MAX_LENGTH, 2)) . 'a'))->value, '8bit'));

        $this->expectException(\InvalidArgumentException::class);

        new GraphTemplateComment(str_repeat('é', intdiv(GraphTemplateComment::MAX_LENGTH, 2) + 1));
    }

    public function testAUsageCountsNothingByDefault(): void
    {
        $usage = new GraphTemplateUsage();

        self::assertSame([0, 0, 0], [$usage->services, $usage->metaServices, $usage->commands]);
    }

    private function storage(): GraphTemplate
    {
        return new GraphTemplate(
            new GraphTemplateId(7),
            new GraphTemplateName('Storage'),
            GraphTemplateBaseEnum::Binary,
            0.0,
            true,
            new GraphTemplateComment('disks'),
        );
    }
}
