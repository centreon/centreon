import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';

// glauth users of the openldap profile: the same login in two OUs, each found
// by its own LDAP configuration (directory-a by uid, directory-b by givenName).
const ldapUser = {
  dn: 'cn=centreon-multi,ou=directory-a,ou=users,dc=centreon,dc=com',
  login: 'centreon-multi',
  otherDirectoryPassword: 'centreon-multi-b',
  password: 'centreon-multi-a'
};

const ownConfigurationName = 'ldap-directory-a';

// Created in this order: the own configuration first, then one that does not
// find the user, then one that finds the same login in another OU.
const ldapConfigurations = [
  {
    alias: 'uid',
    autoImport: '1',
    filter: '(&(uid=%s)(ou=directory-a)(objectClass=posixAccount))',
    name: ownConfigurationName
  },
  {
    alias: 'uid',
    autoImport: '0',
    filter: '(&(uid=%s)(ou=directory-x)(objectClass=posixAccount))',
    name: 'ldap-directory-x'
  },
  {
    alias: 'givenname',
    autoImport: '0',
    filter: '(&(givenName=%s)(ou=directory-b)(objectClass=posixAccount))',
    name: 'ldap-directory-b'
  }
];

const sharedLdapParameters = {
  bind_dn: 'cn=admin,dc=centreon,dc=com',
  bind_pass: 'centreon',
  group_base_search: 'dc=centreon,dc=com',
  group_filter: '(&(cn=%s)(objectClass=groupOfNames))',
  group_member: 'member',
  group_name: 'cn',
  ldap_auto_sync: '1',
  ldap_contact_tmpl: 'contact_template',
  ldap_search_limit: '60',
  ldap_search_timeout: '60',
  ldap_srv_dns: '0',
  ldap_store_password: '1',
  ldap_sync_interval: '1',
  ldap_template: 'Posix',
  protocol_version: '3',
  user_base_search: 'dc=centreon,dc=com',
  user_email: 'mail',
  user_firstname: 'givenname',
  user_lastname: 'sn',
  user_name: 'cn',
  user_pager: 'mobile'
};

const buildContactQuery = (): string =>
  `SELECT c.contact_ldap_dn, a.ar_name
  FROM contact c
  LEFT JOIN auth_ressource a ON a.ar_id = c.ar_id
  WHERE c.contact_alias = ?`;

const buildForceLdapSyncQuery = (): string =>
  "UPDATE contact SET contact_ldap_required_sync = '1' WHERE contact_alias = ?";

const buildUnlinkLdapConfigurationQuery = (): string =>
  'UPDATE contact SET ar_id = NULL WHERE contact_alias = ?';

const clapi = (object: string, action: string, values: string): void => {
  cy.executeActionViaClapi({ bodyContent: { action, object, values } });
};

const logInAsLdapUser = (
  password: string
): Cypress.Chainable<Cypress.Response<unknown>> =>
  cy.clearCookies().request({
    body: { login: ldapUser.login, password },
    failOnStatusCode: false,
    method: 'POST',
    url: INTERCEPTORS.api.local_authentication
  });

const checkContactIsLinkedToOwnConfiguration = (): void => {
  cy.requestOnDatabase({
    database: 'centreon',
    params: [ldapUser.login],
    query: buildContactQuery()
  }).then(([rows]) => {
    expect(rows, `contact ${ldapUser.login}`).to.have.length(1);
    expect(rows[0].ar_name).to.eq(ownConfigurationName);
    expect(rows[0].contact_ldap_dn).to.eq(ldapUser.dn);
  });
};

beforeEach(() => {
  cy.startContainers({ profiles: ['openldap'] });
});

afterEach(() => {
  cy.stopContainers();
});

Given(
  'several LDAP configurations find the same login in different OUs',
  () => {
    // The stack configuration finds every uid: keep only the ones of this feature.
    clapi('LDAP', 'SETPARAM', 'openldap;enable;0');

    ldapConfigurations.forEach(({ alias, autoImport, filter, name }) => {
      clapi('LDAP', 'ADD', `${name};${name}`);
      clapi('LDAP', 'ADDSERVER', `${name};openldap;389;0;0`);
      Object.entries({
        ...sharedLdapParameters,
        alias,
        ldap_auto_import: autoImport,
        user_filter: filter
      }).forEach(([parameter, value]) => {
        clapi('LDAP', 'SETPARAM', `${name};${parameter};${value}`);
      });
    });
  }
);

Given('the ldap user has been imported through its own configuration', () => {
  logInAsLdapUser(ldapUser.password).its('status').should('eq', 200);
  checkContactIsLinkedToOwnConfiguration();
});

Given('the LDAP synchronization is forced for the ldap user', () => {
  cy.requestOnDatabase({
    database: 'centreon',
    params: [ldapUser.login],
    query: buildForceLdapSyncQuery()
  });
});

Given('the contact has lost its LDAP configuration', () => {
  cy.requestOnDatabase({
    database: 'centreon',
    params: [ldapUser.login],
    query: buildUnlinkLdapConfigurationQuery()
  });
});

When('the ldap user logs in with a wrong password', () => {
  logInAsLdapUser(`${ldapUser.password}-wrong`).as('loginResponse');
});

When(
  'the ldap user logs in with the password of the same login in the other OU',
  () => {
    logInAsLdapUser(ldapUser.otherDirectoryPassword).as('loginResponse');
  }
);

When('the ldap user logs in with its own password', () => {
  logInAsLdapUser(ldapUser.password).as('loginResponse');
});

Then('the login is refused', () => {
  cy.get('@loginResponse').its('status').should('eq', 401);
});

Then('the login succeeds', () => {
  cy.get('@loginResponse').its('status').should('eq', 200);
});

Then('the contact is still linked to its own configuration and DN', () => {
  checkContactIsLinkedToOwnConfiguration();
});

Then('the ldap user can still log in with its own password', () => {
  logInAsLdapUser(ldapUser.password).its('status').should('eq', 200);
});
