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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateBaseEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateComment;
use App\MonitoringConfiguration\Infrastructure\Dbal\GraphTemplateTransformer;
use PHPUnit\Framework\TestCase;

final class GraphTemplateTransformerTest extends TestCase
{
    public function testItReadsAStoredTemplate(): void
    {
        $template = (new GraphTemplateTransformer())->transform([
            'graph_id' => '3', 'name' => 'Storage', 'base' => '1024', 'lower_limit' => '0', 'default_tpl1' => '1', 'comment' => 'disks',
        ]);

        self::assertSame(3, $template->id()->value);
        self::assertSame('Storage', $template->name->value);
        self::assertSame(GraphTemplateBaseEnum::Binary, $template->base);
        self::assertSame(0.0, $template->minimumValue);
        self::assertTrue($template->isDefault);
        self::assertSame('disks', $template->comment?->value);
    }

    public function testItReadsWhatLegacyLeftUnsetOrOdd(): void
    {
        $template = (new GraphTemplateTransformer())->transform([
            'graph_id' => 4, 'name' => ' Odd ', 'base' => null, 'lower_limit' => null, 'default_tpl1' => null, 'comment' => '  ',
        ]);

        self::assertSame(' Odd ', $template->name->value);
        self::assertSame(GraphTemplateBaseEnum::Decimal, $template->base);
        self::assertNull($template->minimumValue);
        self::assertFalse($template->isDefault);
        self::assertNull($template->comment);
    }

    public function testItDecodesTheTextsLegacyHtmlEncoded(): void
    {
        $template = (new GraphTemplateTransformer())->transform([
            'graph_id' => 6, 'name' => htmlentities('Mémoire & swap \'a\' <b>', ENT_QUOTES, 'UTF-8'), 'base' => 1000, 'lower_limit' => null,
            'default_tpl1' => '0', 'comment' => htmlentities("Bytes & \"bits\"\nété", ENT_QUOTES, 'UTF-8'),
        ]);

        self::assertSame('Mémoire & swap \'a\' <b>', $template->name->value);
        self::assertSame("Bytes & \"bits\"\nété", $template->comment?->value);
    }

    public function testItCutsACommentTooLongWithoutBreakingACharacter(): void
    {
        // one byte too many, then a two-byte character that the cut must not split
        $template = (new GraphTemplateTransformer())->transform([
            'graph_id' => 7, 'name' => 'n', 'base' => 1000, 'lower_limit' => null, 'default_tpl1' => '0',
            'comment' => str_repeat('a', GraphTemplateComment::MAX_LENGTH - 1) . 'éé',
        ]);

        self::assertSame(str_repeat('a', GraphTemplateComment::MAX_LENGTH - 1), $template->comment?->value);
    }

    public function testItKeepsTheDigitsOfTheFloatColumn(): void
    {
        // what a binary protocol returns for a FLOAT column holding 0.1
        $template = (new GraphTemplateTransformer())->transform([
            'graph_id' => 5, 'name' => 'n', 'base' => 2000, 'lower_limit' => 0.10000000149011612, 'default_tpl1' => '0', 'comment' => null,
        ]);

        self::assertSame(0.1, $template->minimumValue);
        self::assertSame(GraphTemplateBaseEnum::Decimal, $template->base);
    }
}
