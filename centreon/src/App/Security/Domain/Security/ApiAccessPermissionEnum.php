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

namespace App\Security\Domain\Security;

/**
 * What a user may reach of the API when calling it directly, with an API token, rather than through the web
 * interface.
 */
enum ApiAccessPermissionEnum: string
{
    // The contact's "Reach API Realtime" right: monitoring, as opposed to configuration.
    case CanReachRealtimeApi = 'can_reach_realtime_api';
}
