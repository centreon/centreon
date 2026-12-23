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

$rectorConfig = require_once __DIR__ . '/rector/config/base.strict.php';

return $rectorConfig
    ->withCache(__DIR__ . '/var/cache/rector.tools')
    ->withPaths([
        // directories
        __DIR__ . '/php-cs-fixer',
        __DIR__ . '/phpstan',
        __DIR__ . '/rector',
        __DIR__ . '/tests',
        // files
        __DIR__ . '/.php-cs-fixer.php',
        __DIR__ . '/rector.php',
    ])
    ->withSkip([
        __DIR__ . '/php-cs-fixer/src/Php82MbStrFunctionsFixer.php', // conflicts with fully_qualified_strict_types cs-fixer rule on phpdoc generics
    ]);
