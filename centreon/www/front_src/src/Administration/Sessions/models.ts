export interface SessionUser {
  id: number;
  // contact_admin only: Cloud administration does not set it.
  isAdmin: boolean;
  // A Cloud administrator, independent of isAdmin.
  isCloudAdmin: boolean;
  // A disabled user cannot log in, but keeps the sessions opened before.
  isEnabled: boolean;
  name: string;
}

// The menu page the session was last seen on.
export interface SessionPosition {
  // The menu name, untranslated.
  name: string;
  // Within the web interface: a React route or a legacy `/main.php` URL.
  url: string;
}

// Sent for an LDAP user, to a viewer who may request their synchronization.
export interface SessionLdap {
  // When the user's data was last read from the directory; null when never.
  lastSynchronization: string | null;
}

// Why the API refuses an action on the user of the session.
export enum SessionActionRefusal {
  AdministratorSessions = 'administrator_sessions',
  LdapAuthenticationDisabled = 'ldap_authentication_disabled',
  NotAnLdapUser = 'not_an_ldap_user',
  OwnSessions = 'own_sessions'
}

// What the user browsing the page may do to the user of the session, and
// why not when the refusal is about that user.
export interface SessionActions {
  logOut: boolean;
  logOutRefusal: SessionActionRefusal | null;
  requestLdapSynchronization: boolean;
  requestLdapSynchronizationRefusal: SessionActionRefusal | null;
}

export interface Session {
  // Null when the user browsing the page may take no action.
  actions: SessionActions | null;
  id: number;
  ipAddress: string | null;
  lastRequest: string | null;
  ldap: SessionLdap | null;
  position: SessionPosition | null;
  user: SessionUser;
}
