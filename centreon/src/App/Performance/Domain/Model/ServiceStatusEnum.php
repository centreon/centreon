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

namespace App\Performance\Domain\Model;

/**
 * The state of a service, as the monitoring engine logs it: backed by the engine's own code, which the logs store.
 */
enum ServiceStatusEnum: int
{
    case Ok = 0;
    case Warning = 1;
    case Critical = 2;
    case Unknown = 3;

    /**
     * The name the API gives the state.
     *
     * @return 'ok'|'warning'|'critical'|'unknown'
     */
    public function label(): string
    {
        return match ($this) {
            self::Ok => 'ok',
            self::Warning => 'warning',
            self::Critical => 'critical',
            self::Unknown => 'unknown',
        };
    }
}
