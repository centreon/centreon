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

use App\Monitoring\Infrastructure\Engine\CentcoreEngineCommandSender;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Test-env service bindings for the App\Monitoring module.
 * New App\Monitoring test doubles belong here.
 */
return static function (ContainerConfigurator $containerConfigurator): void {
    // The engine commands of the test suite land under the cache directory, never in the centcore directory
    // Gorgone reads: the tests read them back from there.
    $containerConfigurator->parameters()
        ->set('test.monitoring.var_lib_directory', '%kernel.cache_dir%/var-lib');

    $containerConfigurator->services()
        ->get(CentcoreEngineCommandSender::class)
        ->arg('$varLibDirectory', '%test.monitoring.var_lib_directory%');
};
