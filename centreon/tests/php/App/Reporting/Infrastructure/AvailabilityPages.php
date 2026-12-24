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

namespace Tests\App\Reporting\Infrastructure;

/**
 * The topology pages of Reporting > Availability, with their parents, and the menu access rights, see
 * Centreon\Domain\Repository\TopologyRepository.
 */
final class AvailabilityPages
{
    public const READ_WRITE = 1;
    public const READ_ONLY = 2;
    public const HOSTS = [3, 307, 30701];
    public const SERVICES = [3, 307, 30702];
    public const HOST_GROUPS = [3, 307, 30703];
    public const SERVICE_GROUPS = [3, 307, 30704];
}
