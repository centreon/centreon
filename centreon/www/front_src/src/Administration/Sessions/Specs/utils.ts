import { screen } from '@testing-library/react';

// What the API answers, in the shape it answers it: JSON-LD, snake_case keys,
// every nested object with its type, null values sent as null.
interface UserFlags {
  isAdmin?: boolean;
  isCloudAdmin?: boolean;
  isEnabled?: boolean;
}

const user = (
  id: number,
  name: string,
  { isAdmin = false, isCloudAdmin = false, isEnabled = true }: UserFlags = {}
) => ({
  '@type': 'SessionUserOutput',
  id,
  is_admin: isAdmin,
  is_cloud_admin: isCloudAdmin,
  is_enabled: isEnabled,
  name
});

const position = (name: string, url: string) => ({
  '@type': 'SessionPositionOutput',
  name,
  url
});

const ldap = (lastSynchronization: string | null) => ({
  '@type': 'SessionLdapOutput',
  last_synchronization: lastSynchronization
});

interface SessionFields {
  id: number;
  ipAddress: string | null;
  lastRequest: string | null;
  ldap: ReturnType<typeof ldap> | null;
  position: ReturnType<typeof position> | null;
  user: ReturnType<typeof user>;
}

const session = (fields: SessionFields) => ({
  '@id': `/centreon/api/administration/sessions/${fields.id}`,
  '@type': 'Session',
  id: fields.id,
  ip_address: fields.ipAddress,
  last_request: fields.lastRequest,
  ldap: fields.ldap,
  position: fields.position,
  user: fields.user
});

export const markupName = '<img src=x onerror=alert(1)>';

export const adminUserId = 1;
export const ldapUserId = 2;
export const localUserId = 3;
export const neverSyncedUserId = 4;
export const ldapAdminUserId = 5;
export const cloudAdminUserId = 6;

// The administrator browsing the page.
const adminSession = session({
  id: 10,
  ipAddress: '192.0.2.10',
  lastRequest: '2026-12-19T09:30:00+00:00',
  ldap: null,
  position: position('Sessions', '/administration/sessions'),
  user: user(adminUserId, 'admin', { isAdmin: true })
});

// An LDAP user logged in from two browsers, synchronized once.
const ldapSessions = [
  session({
    id: 11,
    ipAddress: '192.0.2.11',
    lastRequest: '2026-12-19T08:05:00+00:00',
    ldap: ldap('2023-07-22T04:26:40+00:00'),
    position: position('Contacts / Users', '/main.php?p=60301'),
    user: user(ldapUserId, 'directory-user')
  }),
  session({
    id: 12,
    ipAddress: '192.0.2.12',
    lastRequest: null,
    ldap: ldap('2023-07-22T04:26:40+00:00'),
    position: null,
    user: user(ldapUserId, 'directory-user')
  })
];

const localSession = session({
  id: 13,
  ipAddress: '2001:db8::13',
  lastRequest: '2026-12-18T23:59:00+00:00',
  ldap: null,
  position: position('Centreon UI', '/main.php?p=50110&o=general'),
  user: user(localUserId, markupName)
});

const neverSyncedSession = session({
  id: 14,
  ipAddress: '192.0.2.14',
  lastRequest: '2026-12-19T07:00:00+00:00',
  ldap: ldap(null),
  position: null,
  // disabled since they logged in
  user: user(neverSyncedUserId, 'new-directory-user', { isEnabled: false })
});

// An administrator who logs in through LDAP.
const ldapAdminSession = session({
  id: 15,
  ipAddress: '192.0.2.15',
  lastRequest: '2026-12-19T06:00:00+00:00',
  ldap: ldap('2023-07-22T04:26:40+00:00'),
  position: null,
  user: user(ldapAdminUserId, 'directory-admin', { isAdmin: true })
});

// A Cloud administrator, who is no Centreon administrator.
const cloudAdminSession = session({
  id: 16,
  ipAddress: '192.0.2.16',
  lastRequest: '2026-12-19T05:00:00+00:00',
  ldap: null,
  position: null,
  user: user(cloudAdminUserId, 'cloud-admin', { isCloudAdmin: true })
});

const toCollection = (member: Array<object>) => ({
  '@context': '/centreon/api/contexts/Session',
  '@id': '/centreon/api/administration/sessions',
  '@type': 'Collection',
  member,
  totalItems: member.length
});

interface Viewer {
  // Whether the user browsing the page has the read-write access to it.
  canWrite: boolean;
  // Whether the user browsing the page is an administrator.
  isAdmin: boolean;
  // The user browsing the page.
  viewerId: number;
}

export interface SessionsResponseProps extends Viewer {
  // LDAP authentication is disabled: no LDAP synchronization is granted.
  isLdapAuthenticationDisabled?: boolean;
  // The listing also has a Cloud administrator.
  withCloudAdministrator?: boolean;
  // The listing also has an administrator who logs in through LDAP.
  withLdapAdministrator?: boolean;
  // Once the LDAP user is logged out, the listing comes without them.
  withoutLdapUser?: boolean;
}

// As the API answers the viewer:
// - the address and the position go to an administrator only;
// - the LDAP details and the actions to whoever may act: an administrator, or
//   a user with the read-write access;
// - an action is refused on oneself, and on an administrator unless the
//   viewer is one; the LDAP synchronization also on a non-LDAP user, and on
//   everyone while LDAP authentication is disabled; each with its reason.
export const getSessionsResponse = ({
  canWrite,
  isAdmin,
  isLdapAuthenticationDisabled = false,
  viewerId,
  withCloudAdministrator = false,
  withLdapAdministrator = false,
  withoutLdapUser = false
}: SessionsResponseProps) => {
  const sessions = [
    adminSession,
    ...(withoutLdapUser ? [] : ldapSessions),
    localSession,
    neverSyncedSession,
    ...(withLdapAdministrator ? [ldapAdminSession] : []),
    ...(withCloudAdministrator ? [cloudAdminSession] : [])
  ];
  const mayAct = isAdmin || canWrite;

  const getUserRefusal = (member: (typeof sessions)[number]): string | null => {
    if (member.user.id === viewerId) {
      return 'own_sessions';
    }

    const isAdministrator = member.user.is_admin || member.user.is_cloud_admin;

    return isAdministrator && !isAdmin ? 'administrator_sessions' : null;
  };

  const getLdapRefusal = (member: (typeof sessions)[number]): string | null => {
    if (member.ldap === null) {
      return 'not_an_ldap_user';
    }

    return isLdapAuthenticationDisabled ? 'ldap_authentication_disabled' : null;
  };

  return toCollection(
    sessions.map((member) => {
      const userRefusal = getUserRefusal(member);
      const ldapRefusal = userRefusal ?? getLdapRefusal(member);

      return {
        ...member,
        actions: mayAct
          ? {
              '@type': 'SessionActionsOutput',
              log_out: userRefusal === null,
              log_out_refusal: userRefusal,
              request_ldap_synchronization: ldapRefusal === null,
              request_ldap_synchronization_refusal: ldapRefusal
            }
          : null,
        ip_address: isAdmin ? member.ip_address : null,
        ldap: mayAct ? member.ldap : null,
        position: isAdmin ? member.position : null
      };
    })
  );
};

// The row of a session, found by its IP address, the one value no two rows
// share.
export const rowOf = (ipAddress: string): HTMLElement => {
  const row = screen.getByText(ipAddress).closest('[role="row"]');

  if (!(row instanceof HTMLElement)) {
    throw new Error(`No row holds ${ipAddress}`);
  }

  return row;
};

// The row of a user's session, for a viewer the address is withheld from.
export const rowOfUser = (name: string): HTMLElement => {
  const [cell] = screen.getAllByText(name);
  const row = cell.closest('[role="row"]');

  if (!(row instanceof HTMLElement)) {
    throw new Error(`No row holds ${name}`);
  }

  return row;
};
