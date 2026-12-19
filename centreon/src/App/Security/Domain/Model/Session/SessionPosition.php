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

namespace App\Security\Domain\Model\Session;

/**
 * The menu page a session was last seen on.
 */
final readonly class SessionPosition
{
    /**
     * @param int $page the topology page number
     * @param string $name the untranslated menu name
     * @param ?string $urlOptions the query string the legacy page is opened with, such as "&o=c"
     * @param ?string $reactUrl the route of the page when it is a React page, null for a legacy page
     */
    public function __construct(
        public int $page,
        public string $name,
        public ?string $urlOptions,
        public ?string $reactUrl,
    ) {
    }
}
