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
 * The actions of the Administration > Sessions page, granted by the read-write access to its menu. Never on oneself,
 * and on an administrator, a Centreon or a Cloud one, by a Centreon administrator only.
 */
enum SessionActionEnum: string
{
    /** Ends every session of a user. */
    case CloseUserSessions = 'sessions_close_user_sessions';

    /** Ends every session of an LDAP user, whose data is synchronized from the directory at the next login. */
    case RequestLdapSynchronization = 'sessions_request_ldap_synchronization';
}
