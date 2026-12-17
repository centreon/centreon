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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\GraphCurve;

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveLegend;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The name, metric name and legend share their rules: trimmed, bounded, without markup nor control characters.
 */
final class GraphCurveTextsTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string, int}>
     */
    public static function texts(): iterable
    {
        yield 'name' => [GraphCurveName::class, 255];

        yield 'metric name' => [GraphCurveMetricName::class, 200];

        yield 'legend' => [GraphCurveLegend::class, 200];
    }

    /**
     * @param class-string<GraphCurveName|GraphCurveMetricName|GraphCurveLegend> $class
     */
    #[DataProvider('texts')]
    public function testItKeepsAValidValue(string $class, int $maxLength): void
    {
        self::assertSame('Traffic in (bits/s) * 8 & "out"', (new $class('Traffic in (bits/s) * 8 & "out"'))->value);
        self::assertSame(str_repeat('a', $maxLength), (new $class(str_repeat('a', $maxLength)))->value);
        self::assertSame('0', (new $class('0'))->value);
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function invalidValues(): iterable
    {
        foreach (self::texts() as $label => [$class, $maxLength]) {
            yield "{$label}: empty" => [$class, ''];

            yield "{$label}: too long" => [$class, str_repeat('a', $maxLength + 1)];

            yield "{$label}: leading blank" => [$class, ' a'];

            yield "{$label}: trailing blank" => [$class, "a\t"];

            yield "{$label}: markup" => [$class, '<b>a</b>'];

            yield "{$label}: greater-than sign" => [$class, 'a > b'];

            yield "{$label}: line break" => [$class, "a\nb"];

            yield "{$label}: NUL" => [$class, "a\0b"];
        }
    }

    /**
     * @param class-string<GraphCurveName|GraphCurveMetricName|GraphCurveLegend> $class
     */
    #[DataProvider('invalidValues')]
    public function testItRejectsAnInvalidValue(string $class, string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new $class($value);
    }

    public function testTheCopyNameAppendsTheCopyNumber(): void
    {
        self::assertSame('cpu_3', GraphCurveName::copyName(new GraphCurveName('cpu'), 3));
    }

    public function testTheCopyNumberIsPositive(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        GraphCurveName::copyName(new GraphCurveName('cpu'), 0);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function metricPatterns(): iterable
    {
        yield 'a plain name' => ['traffic_in', true];

        yield 'a wildcard' => ['disk_*_used', true];

        yield 'a slash' => ['/var', true];

        yield 'an escaped bracket' => ['disk\[1\]', true];

        yield 'an unclosed bracket' => ['disk[1', false];

        yield 'an unclosed group' => ['used(', false];

        yield 'a quantifier with nothing to repeat' => ['+used', false];
    }

    #[DataProvider('metricPatterns')]
    public function testItTellsWhetherTheGraphsCanReadAMetricName(string $value, bool $isReadable): void
    {
        self::assertSame($isReadable, GraphCurveMetricName::isReadableByTheGraphs($value));
    }

    public function testCheckingAPatternLeavesTheErrorHandlerAsItWas(): void
    {
        $handler = static fn (): bool => false;
        set_error_handler($handler);
        try {
            self::assertFalse(GraphCurveMetricName::isReadableByTheGraphs('disk[1'));
            self::assertSame($handler, set_error_handler(null));
            restore_error_handler();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function metricMatches(): iterable
    {
        yield 'the same name, in another case' => ['Traffic_In', 'traffic_in', true];

        yield 'a whole name only' => ['traffic', 'traffic_in', false];

        yield 'a wildcard' => ['disk_*_used', 'disk_var_log_used', true];

        yield 'a slash' => ['/var', '/var', true];

        yield 'a regular expression' => ['traffic_(in|out)', 'traffic_out', true];
    }

    #[DataProvider('metricMatches')]
    public function testTheGraphPatternMatchesTheMetricsTheGraphsStyle(string $value, string $metric, bool $isMatched): void
    {
        self::assertSame($isMatched, preg_match(GraphCurveMetricName::graphPattern($value), $metric) === 1);
    }

    public function testTheGraphPatternIsBuiltAsTheGraphsBuildIt(): void
    {
        $graphs = (string) file_get_contents(\dirname(__DIR__, 7) . '/www/class/centreonGraphNg.class.php');

        // the two lines graphPattern() mirrors: if they change, graphPattern() must follow
        self::assertStringContainsString(<<<'PHP'
            $metricPattern = '/^' . str_replace('/', '\/', $dsVal['ds_name']) . '$/i';
                        $metricPattern = str_replace('*', '.*', $metricPattern);
            PHP, $graphs);
    }

    public function testACommentKeepsLineBreaksAndMarkup(): void
    {
        self::assertSame("First line\n<second>", (new GraphCurveComment("First line\n<second>"))->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidComments(): iterable
    {
        yield 'empty' => [''];

        yield 'blank' => [" \n "];

        yield 'too long' => [str_repeat('a', GraphCurveComment::MAX_LENGTH + 1)];

        yield 'too many bytes' => [str_repeat('é', intdiv(GraphCurveComment::MAX_LENGTH, 2) + 1)];
    }

    #[DataProvider('invalidComments')]
    public function testItRejectsAnInvalidComment(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GraphCurveComment($value);
    }
}
