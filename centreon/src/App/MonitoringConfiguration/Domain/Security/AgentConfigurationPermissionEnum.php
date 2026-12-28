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

namespace App\MonitoringConfiguration\Domain\Security;

enum AgentConfigurationPermissionEnum: string
{
    case CanReadAndWrite = 'installation_command_read_write';

    // On a Cloud platform, an agent linked to the central server is left to the administrators.
    case CanManageCentral = 'can_manage_central_agent_configuration';

    // Otherwise a user only refers to the tokens they created.
    case CanUseEveryToken = 'can_use_every_agent_token';
}
