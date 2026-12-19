import { screen } from '@testing-library/react';

// What the API answers, in the shape it answers it: JSON-LD, snake_case keys,
// every nested object with its type, null values sent as null.
const user = (id: number, name: string, isAdmin = false) => ({
  '@type': 'SessionUserOutput',
  id,
  is_admin: isAdmin,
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

export const xssName = '<img src=x onerror=alert(1)>';

export const adminUserId = 1;
export const ldapUserId = 2;
export const localUserId = 3;
export const neverSyncedUserId = 4;

// The administrator browsing the page.
const adminSession = session({
  id: 10,
  ipAddress: '192.0.2.10',
  lastRequest: '2026-12-19T09:30:00+00:00',
  ldap: null,
  position: position('Sessions', '/administration/sessions'),
  user: user(adminUserId, 'admin', true)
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
  user: user(localUserId, xssName)
});

const neverSyncedSession = session({
  id: 14,
  ipAddress: '192.0.2.14',
  lastRequest: '2026-12-19T07:00:00+00:00',
  ldap: ldap(null),
  position: null,
  user: user(neverSyncedUserId, 'new-directory-user')
});

const toCollection = (member: Array<object>) => ({
  '@context': '/centreon/api/contexts/Session',
  '@id': '/centreon/api/administration/sessions',
  '@type': 'Collection',
  member,
  totalItems: member.length
});

// As an administrator receives them: with the LDAP details.
export const adminSessionsResponse = toCollection([
  adminSession,
  ...ldapSessions,
  localSession,
  neverSyncedSession
]);

// As any other user receives them: without the address, the position nor the
// LDAP details.
export const readerSessionsResponse = toCollection(
  adminSessionsResponse.member.map((member) => ({
    ...member,
    ip_address: null,
    ldap: null,
    position: null
  }))
);

// Once the LDAP user is logged out.
export const withoutLdapUserResponse = toCollection([
  adminSession,
  localSession,
  neverSyncedSession
]);

// The row of a session, found by its IP address, the one value no two rows
// share.
export const rowOf = (ipAddress: string): HTMLElement => {
  const row = screen.getByText(ipAddress).closest('[role="row"]');

  if (!(row instanceof HTMLElement)) {
    throw new Error(`No row holds ${ipAddress}`);
  }

  return row;
};
