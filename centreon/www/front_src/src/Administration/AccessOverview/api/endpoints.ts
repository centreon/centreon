// Served by API Platform at `./api`, not under the default `./api/latest`.
export const accessOverviewBaseEndpoint = './api';

export const accessOverviewEndpoint = '/administration/access_overview';

export const getUserAccessEndpoint = (id: number): string =>
  `${accessOverviewEndpoint}/users/${id}`;
