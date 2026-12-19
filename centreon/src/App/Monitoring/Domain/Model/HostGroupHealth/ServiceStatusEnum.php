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

namespace App\Monitoring\Domain\Model\HostGroupHealth;

/**
 * The current status of a monitored service, as the engines report it.
 */
enum ServiceStatusEnum: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Critical = 'critical';
    case Unknown = 'unknown';
    case Pending = 'pending';

    /**
     * Whether the status is a problem: warning, critical or unknown.
     */
    public function isProblem(): bool
    {
        return match ($this) {
            self::Warning, self::Critical, self::Unknown => true,
            self::Ok, self::Pending => false,
        };
    }
}
