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
 * Why an action of the Administration > Sessions page is refused on a user, to a viewer who may otherwise take it.
 */
enum SessionActionRefusalEnum: string
{
    /** The user is the viewer: the action would end the very session it is asked from. */
    case OwnSessions = 'own_sessions';

    /** The user is a Centreon or a Cloud administrator, and the viewer is no Centreon administrator. */
    case AdministratorSessions = 'administrator_sessions';

    /** The user does not log in through LDAP: there is nothing to read again from a directory. */
    case NotAnLdapUser = 'not_an_ldap_user';

    /** LDAP authentication is disabled: nobody logs in through a directory, so the voter refuses every user. */
    case LdapAuthenticationDisabled = 'ldap_authentication_disabled';
}
