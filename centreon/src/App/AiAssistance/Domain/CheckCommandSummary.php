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

namespace App\AiAssistance\Domain;

/**
 * Reduces a check command line to what is safe and useful to send to an LLM: the plugin's base name and the options
 * in order. Only the values of a few allowlisted options (plugin and mode selection, thresholds) are kept, because any
 * other value (community, password, token, host, URL) may be a secret. Positional arguments are dropped.
 */
final class CheckCommandSummary
{
    private const ALLOWED_VALUE_OPTIONS = ['--plugin', '--mode', '-w', '-c'];
    private const ALLOWED_VALUE_PREFIXES = ['--warning', '--critical'];
    private const MASK = '***';

    /**
     * @return non-empty-string|null null when the command line holds no command
     */
    public static function fromCommandLine(string $commandLine): ?string
    {
        $tokens = self::tokenize($commandLine);
        if ($tokens === []) {
            return null;
        }

        $executable = self::baseName(array_shift($tokens));
        $parts = [$executable];
        $count = \count($tokens);

        for ($index = 0; $index < $count; ++$index) {
            $token = $tokens[$index];
            if (! self::isOption($token)) {
                continue;
            }

            $value = null;
            $equals = mb_strpos($token, '=');
            if ($equals !== false) {
                $value = mb_substr($token, $equals + 1);
                $token = mb_substr($token, 0, $equals);
            } elseif (isset($tokens[$index + 1]) && ! self::isOption($tokens[$index + 1])) {
                $value = $tokens[++$index];
            }

            // `-psecret`: a short option with its value glued on
            if (! str_starts_with($token, '--') && \mb_strlen($token) > 2) {
                $token = mb_substr($token, 0, 2);
                $value = null;
            }

            $parts[] = $value !== null && self::keepsValue($token) && ! str_contains($value, self::MASK)
                ? self::renderOption($token, $value)
                : $token;
        }

        return $executable === '' ? null : implode(' ', $parts);
    }

    private static function isOption(string $token): bool
    {
        return \mb_strlen($token) > 1 && $token[0] === '-' && $token !== '--';
    }

    private static function keepsValue(string $name): bool
    {
        if (\in_array($name, self::ALLOWED_VALUE_OPTIONS, true)) {
            return true;
        }
        foreach (self::ALLOWED_VALUE_PREFIXES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private static function renderOption(string $name, string $value): string
    {
        if ($value === '') {
            return $name;
        }
        if (preg_match('/\s/', $value) === 1) {
            $value = "'" . str_replace("'", '', $value) . "'";
        }

        return str_starts_with($name, '--') ? $name . '=' . $value : $name . ' ' . $value;
    }

    private static function baseName(string $path): string
    {
        $position = mb_strrpos($path, '/');

        return $position === false ? $path : mb_substr($path, $position + 1);
    }

    /**
     * Splits like a shell: whitespace separates tokens, '...' and "..." group (also inside a token, as in
     * --opt='a b'), a backslash escapes the next character outside single quotes.
     *
     * @return list<string>
     */
    private static function tokenize(string $commandLine): array
    {
        $tokens = [];
        $current = '';
        $inToken = false;
        $quote = null;
        // bytes, as the index below: every character that matters here is ASCII
        $length = mb_strlen($commandLine, '8bit');

        for ($index = 0; $index < $length; ++$index) {
            $char = $commandLine[$index];

            if ($quote !== null) {
                if ($char === $quote) {
                    $quote = null;
                } elseif ($char === '\\' && $quote === '"' && $index + 1 < $length) {
                    $current .= $commandLine[++$index];
                } else {
                    $current .= $char;
                }
            } elseif ($char === "'" || $char === '"') {
                $quote = $char;
                $inToken = true;
            } elseif ($char === '\\' && $index + 1 < $length) {
                $current .= $commandLine[++$index];
                $inToken = true;
            } elseif (ctype_space($char)) {
                if ($inToken) {
                    $tokens[] = $current;
                    $current = '';
                    $inToken = false;
                }
            } else {
                $current .= $char;
                $inToken = true;
            }
        }
        if ($inToken) {
            $tokens[] = $current;
        }

        return $tokens;
    }
}
