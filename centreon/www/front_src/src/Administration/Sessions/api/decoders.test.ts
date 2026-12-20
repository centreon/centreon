import { SessionActionRefusal } from '../models';
import { sessionDecoder, sessionsListDecoder } from './decoders';

const ldapUserSession = {
  '@id': '/centreon/api/administration/sessions/3',
  '@type': 'Session',
  actions: {
    '@type': 'SessionActionsOutput',
    log_out: true,
    log_out_refusal: null,
    request_ldap_synchronization: false,
    request_ldap_synchronization_refusal: 'ldap_authentication_disabled'
  },
  id: 3,
  ip_address: '192.0.2.3',
  last_request: '2026-12-19T09:30:00+00:00',
  ldap: { '@type': 'SessionLdapOutput', last_synchronization: null },
  position: {
    '@type': 'SessionPositionOutput',
    name: 'Contacts / Users',
    url: '/main.php?p=60301'
  },
  user: {
    '@type': 'SessionUserOutput',
    id: 7,
    is_admin: false,
    is_cloud_admin: true,
    is_enabled: false,
    name: 'jane'
  }
};

describe('Sessions decoders', () => {
  it('decodes a session with every detail', () => {
    const decoded = sessionDecoder.decode(ldapUserSession);

    expect(decoded.isOk() && decoded.value).toEqual({
      actions: {
        logOut: true,
        logOutRefusal: null,
        requestLdapSynchronization: false,
        requestLdapSynchronizationRefusal:
          SessionActionRefusal.LdapAuthenticationDisabled
      },
      id: 3,
      ipAddress: '192.0.2.3',
      lastRequest: '2026-12-19T09:30:00+00:00',
      ldap: { lastSynchronization: null },
      position: { name: 'Contacts / Users', url: '/main.php?p=60301' },
      user: {
        id: 7,
        isAdmin: false,
        isCloudAdmin: true,
        isEnabled: false,
        name: 'jane'
      }
    });
  });

  it('decodes the values the API leaves null or out as null', () => {
    const decoded = sessionDecoder.decode({
      id: 4,
      ip_address: null,
      ldap: null,
      user: {
        id: 1,
        is_admin: true,
        is_cloud_admin: false,
        is_enabled: true,
        name: 'admin'
      }
    });

    expect(decoded.isOk() && decoded.value).toEqual({
      actions: null,
      id: 4,
      ipAddress: null,
      lastRequest: null,
      ldap: null,
      position: null,
      user: {
        id: 1,
        isAdmin: true,
        isCloudAdmin: false,
        isEnabled: true,
        name: 'admin'
      }
    });
  });

  it('refuses a refusal the page cannot tell', () => {
    expect(
      sessionDecoder
        .decode({
          ...ldapUserSession,
          actions: {
            ...ldapUserSession.actions,
            log_out: false,
            log_out_refusal: 'unknown'
          }
        })
        .isOk()
    ).toBe(false);
  });

  it('refuses a session without its user', () => {
    expect(sessionDecoder.decode({ id: 5 }).isOk()).toBe(false);
  });

  it('decodes the listing, every session on one page', () => {
    const decoded = sessionsListDecoder.decode({
      member: [ldapUserSession],
      totalItems: 1
    });

    expect(decoded.isOk() && decoded.value.meta).toEqual({
      limit: 1,
      page: 1,
      total: 1
    });
    expect(decoded.isOk() && decoded.value.result).toHaveLength(1);
  });
});
