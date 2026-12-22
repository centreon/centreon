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

namespace Tools\Tests;

use PhpCsFixer\Fixer\FixerInterface;
use PHPStan\Collectors\Collector;
use PHPStan\Rules\Rule;
use PHPUnit\Framework\TestCase;
use Rector\Contract\Rector\RectorInterface;
use Tools\PhpCsFixer\PhpCsFixerRuleSet;

/** Keeps the rule catalogue of README.md in step with the rule classes, their identifiers and their registration. */
final class ReadmeCatalogueTest extends TestCase
{
    private const array SOURCES = [
        'Tools\\PhpStan\\' => __DIR__ . '/../phpstan/src',
        'Tools\\Rector\\' => __DIR__ . '/../rector/src',
        'Tools\\PhpCsFixer\\' => __DIR__ . '/../php-cs-fixer/src',
    ];
    private const array TOOL_TYPES = [
        Rule::class,
        Collector::class,
        RectorInterface::class,
        FixerInterface::class,
    ];
    private const array CONFIGURATIONS = [
        __DIR__ . '/../../centreon/phpstan.*.neon',
        __DIR__ . '/../../centreon-{awie,dsm,open-tickets}/phpstan.*.neon',
        __DIR__ . '/../phpstan/config/*.neon',
        __DIR__ . '/../rector/config/*.php',
        __DIR__ . '/../php-cs-fixer/config/*.php',
    ];
    private const string NOT_REGISTERED = 'Not registered';
    private const string ADR_DIRECTORY = __DIR__ . '/../../centreon/doc/php/adr';

    public function testCataloguesEveryCustomRuleOnce(): void
    {
        $custom = array_keys($this->customClasses());
        $catalogued = array_column($this->rows(), 'class');

        self::assertSame([], array_values(array_diff($custom, $catalogued)), 'Custom rules missing from README.md');
        self::assertSame([], array_values(array_diff($catalogued, $custom)), 'README.md rows naming no custom rule');
        self::assertSame([], array_keys(array_filter(array_count_values($catalogued), static fn (int $count): bool => $count > 1)), 'Rules catalogued more than once in README.md');
    }

    public function testShowsTheIdentifiersEachRuleReports(): void
    {
        $classes = $this->customClasses();
        foreach ($this->rows() as $row) {
            self::assertArrayHasKey($row['class'], $classes, "{$row['class']} is no custom rule");
            $source = file_get_contents((string) (new \ReflectionClass($classes[$row['class']]))->getFileName());
            self::assertIsString($source);
            preg_match_all('/->identifier\\([\'"]([^\'"]+)[\'"]\\)/', $source, $reported);
            self::assertSame(mb_substr_count($source, '->identifier('), count($reported[1]), "{$row['class']} builds an identifier the test cannot read");
            preg_match_all('/`([^`]+)`/', $row['identifier'], $shown);
            $reported = array_values(array_unique($reported[1]));
            $shown = $shown[1];
            sort($reported);
            sort($shown);

            self::assertSame($reported, $shown, "Identifier column of {$row['class']}");
        }
    }

    public function testFilesUnderNotRegisteredExactlyTheRulesNoConfigurationRegisters(): void
    {
        $configurations = '';
        foreach (self::CONFIGURATIONS as $pattern) {
            foreach (glob($pattern, GLOB_BRACE) ?: [] as $file) {
                if (! str_ends_with($file, '.baseline.neon')) {
                    $configurations .= preg_replace(['~/\*.*?\*/~s', '~^\s*(#|//).*$~m', '~^\s*use\s+[^;]+;~m'], '', (string) file_get_contents($file));
                }
            }
        }
        $classes = $this->customClasses();
        $fixerRules = PhpCsFixerRuleSet::getRules();
        foreach ($this->rows() as $row) {
            $class = $row['class'];
            $registered = preg_match("/\\\\{$class}\\b|\\b{$class}::class|new {$class}\\(/", $configurations) === 1;
            $fixer = $classes[$class] ?? '';
            if ($registered && is_subclass_of($fixer, FixerInterface::class)) {
                $registered = ($fixerRules[(new $fixer())->getName()] ?? false) === true;
            }

            self::assertSame($row['table'] !== self::NOT_REGISTERED, $registered, "Registration of {$row['class']}");
        }
    }

    public function testReplacedAdrsNameCustomRulesAndMatchTheAdrFolder(): void
    {
        $readme = file_get_contents(__DIR__ . '/../README.md');
        self::assertIsString($readme);
        self::assertSame(1, preg_match('/^## Replaced ADRs$(.*?)(?=^## |\z)/ms', $readme, $section), 'README.md has no "## Replaced ADRs" section');
        $index = file_get_contents(self::ADR_DIRECTORY . '/index.md');
        self::assertIsString($index);
        $classes = $this->customClasses();
        $rows = 0;
        foreach (explode("\n", $section[1]) as $line) {
            if (preg_match('/^\| (\d{4}(?:, \d{4})*) +\|[^|]+\|([^|]+)\|([^|]+)\|$/', $line, $cells) !== 1) {
                continue;
            }
            ++$rows;
            $checkedBy = trim($cells[2]);
            if (! str_starts_with($checkedBy, 'deptrac')) {
                self::assertSame(1, preg_match('/^`(\w+)`/', $checkedBy, $rule), "Checked by of ADR {$cells[1]}");
                self::assertArrayHasKey($rule[1], $classes, "ADR {$cells[1]} is checked by no custom rule named {$rule[1]}");
            }
            self::assertSame(1, preg_match('~^(removed in|kept, rule added in) \[#(\d+)]\(https://github\.com/centreon/centreon/pull/\2\)$~', trim($cells[3]), $change), "Change of ADR {$cells[1]}");
            foreach (explode(', ', $cells[1]) as $number) {
                $kept = $change[1] !== 'removed in';
                self::assertSame($kept, glob(self::ADR_DIRECTORY . "/{$number}-*.md") !== [], "File of ADR {$number}");
                self::assertSame($kept, str_contains($index, "[{$number}]("), "Index row of ADR {$number}");
            }
        }

        self::assertGreaterThan(0, $rows, 'README.md lists no replaced ADR');
        self::assertSame(mb_substr_count($section[1], "\n| ") - 2, $rows, 'Replaced ADRs rows the test cannot read');
    }

    /**
     * @return array<string, class-string> short class name => class
     */
    private function customClasses(): array
    {
        $classes = [];
        foreach (self::SOURCES as $namespace => $directory) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (! $file instanceof \SplFileInfo) {
                    continue;
                }
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $relative = mb_substr($file->getPathname(), mb_strlen($directory) + 1, -4);
                $class = $namespace . str_replace('/', '\\', $relative);
                if (interface_exists($class)) {
                    continue;
                }
                if (trait_exists($class)) {
                    continue;
                }
                if (enum_exists($class)) {
                    continue;
                }
                self::assertTrue(class_exists($class), "{$file->getPathname()} does not declare {$class}");
                $reflection = new \ReflectionClass($class);
                if ($reflection->isAbstract()) {
                    continue;
                }
                foreach (self::TOOL_TYPES as $type) {
                    if (is_subclass_of($class, $type)) {
                        self::assertArrayNotHasKey($reflection->getShortName(), $classes, "Two custom rules named {$reflection->getShortName()}");
                        $classes[$reflection->getShortName()] = $class;

                        break;
                    }
                }
            }
        }
        ksort($classes);

        return $classes;
    }

    /**
     * @return list<array{class: string, identifier: string, table: string}>
     */
    private function rows(): array
    {
        $readme = file_get_contents(__DIR__ . '/../README.md');
        self::assertIsString($readme);
        self::assertSame(1, preg_match('/^## Custom rules$(.*?)(?=^## |\z)/ms', $readme, $section), 'README.md has no "## Custom rules" section');
        $rows = [];
        $table = '';
        foreach (explode("\n", $section[1]) as $line) {
            if (str_starts_with($line, '### ')) {
                $table = mb_substr($line, 4);
            } elseif (preg_match('/^\| `(\w+)` +\|([^|]*)\|/', $line, $cells) === 1) {
                $rows[] = ['class' => $cells[1], 'identifier' => $cells[2], 'table' => $table];
            }
        }

        return $rows;
    }
}
