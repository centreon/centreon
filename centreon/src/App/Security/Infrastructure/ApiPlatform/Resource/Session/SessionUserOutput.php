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

namespace App\Security\Infrastructure\ApiPlatform\Resource\Session;

final readonly class SessionUserOutput
{
    /**
     * @param string $name as the user was named, markup included: to render as text
     * @param bool $isAdmin a Centreon administrator (contact_admin), not a Cloud administrator
     * @param bool $isCloudAdmin a Cloud administrator, independent of $isAdmin
     * @param bool $isEnabled false for a disabled user, whose open sessions are still listed
     */
    public function __construct(
        public int $id,
        public string $name,
        public bool $isAdmin,
        public bool $isCloudAdmin,
        public bool $isEnabled,
    ) {
    }
}
