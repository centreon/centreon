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
 * Access to the Administration > Sessions page: reading it, acting on it, and seeing where users are.
 */
enum SessionPermissionEnum: string
{
    case CanRead = 'can_read_sessions';
    case CanReadAndWrite = 'can_read_and_write_sessions';

    /**
     * Where the users are: their IP address and the page they are on. Centreon administrators only (contact_admin): no
     * menu right grants it, nor Cloud administration.
     */
    case CanReadConnectionDetails = 'can_read_session_connection_details';
}
