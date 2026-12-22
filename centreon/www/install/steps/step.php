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

require_once __DIR__ . '/../../../bootstrap.php';

$installFactory = new CentreonLegacy\Core\Install\Factory($dependencyInjector);
$information = $installFactory->newInformation();

$parameters = filter_input_array(INPUT_GET);
$action = $parameters['action'] ?? 'stepContent';

switch ($action) {
    case 'stepContent':
        echo $information->getStepContent();
        break;
    case 'nextStep':
        echo $information->nextStepContent($parameters['from'] ?? null);
        break;
    case 'previousStep':
        echo $information->previousStepContent($parameters['from'] ?? null);
        break;
    case 'vaultStep':
        echo $information->vaultStepContent();
        break;
}
