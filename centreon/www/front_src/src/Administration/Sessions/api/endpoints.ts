// Served by API Platform at `./api`, not the legacy `./api/latest`.
export const sessionsBaseEndpoint = './api';

export const sessionsEndpoint = '/administration/sessions';

interface UserEndpointParameters {
  userId: number;
}

// Every session of the user.
export const getUserSessionsEndpoint = ({
  userId
}: UserEndpointParameters): string => `${sessionsEndpoint}/users/${userId}`;

export const getLdapSynchronizationEndpoint = ({
  userId
}: UserEndpointParameters): string =>
  `${getUserSessionsEndpoint({ userId })}/ldap_synchronization`;
