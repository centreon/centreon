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

/**
 * Keeps the README catalogue in step with the custom rules: every rule, collector, Rector rule and fixer of
 * php-tools has a row, and every row names an existing one.
 */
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

    public function testCataloguesEveryCustomRuleAndNothingElse(): void
    {
        $catalogued = $this->cataloguedClasses();
        $custom = $this->customClasses();

        self::assertSame([], array_values(array_diff($custom, $catalogued)), 'Custom rules missing from README.md');
        self::assertSame([], array_values(array_diff($catalogued, $custom)), 'README.md rows naming no custom rule');
    }

    /**
     * @return list<string>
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
                if (! class_exists($class)) {
                    continue;
                }
                if ((new \ReflectionClass($class))->isAbstract()) {
                    continue;
                }
                foreach (self::TOOL_TYPES as $type) {
                    if (is_subclass_of($class, $type)) {
                        $classes[] = (new \ReflectionClass($class))->getShortName();

                        break;
                    }
                }
            }
        }
        sort($classes);

        return $classes;
    }

    /**
     * @return list<string>
     */
    private function cataloguedClasses(): array
    {
        $readme = file_get_contents(__DIR__ . '/../README.md');
        self::assertIsString($readme);
        self::assertSame(1, preg_match('/^## Custom rules$(.*?)^## /ms', $readme, $section), 'README.md has no "## Custom rules" section');
        preg_match_all('/^\| `(\w+)` +\|/m', $section[1], $matches);
        $classes = array_values(array_unique($matches[1]));
        sort($classes);

        return $classes;
    }
}
