import {
  getLdapSynchronizationEndpoint,
  getUserSessionsEndpoint,
  sessionsEndpoint
} from './endpoints';

describe('Sessions endpoints', () => {
  it('lists every session', () => {
    expect(sessionsEndpoint).toBe('/administration/sessions');
  });

  it('names the sessions of a user', () => {
    expect(getUserSessionsEndpoint({ userId: 12 })).toBe(
      '/administration/sessions/users/12'
    );
  });

  it('names the LDAP synchronization of a user', () => {
    expect(getLdapSynchronizationEndpoint({ userId: 12 })).toBe(
      '/administration/sessions/users/12/ldap_synchronization'
    );
  });
});
