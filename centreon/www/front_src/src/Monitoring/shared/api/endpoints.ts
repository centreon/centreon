import { buildListingEndpoint } from '@centreon/ui';

// The monitoring pages rewritten on the new API are served by API Platform at
// `./api`, not the legacy `./api/latest`.
export const monitoringBaseEndpoint = './api';

// The selector option of the resource a deep link names, found by its exact
// ids: the host, or the service of the host.
export const getDeepLinkResourceEndpoint = ({
  endpoints,
  hostId,
  serviceId
}: {
  endpoints: { hosts: string; services: string };
  hostId: number;
  serviceId: number | null;
}): string =>
  buildListingEndpoint({
    apiFormat: 'JSON-LD',
    baseEndpoint: serviceId === null ? endpoints.hosts : endpoints.services,
    customQueryParameters:
      serviceId === null
        ? [{ name: 'id', value: hostId }]
        : [
            { name: 'host_id', value: hostId },
            { name: 'service_id', value: serviceId }
          ],
    parameters: { limit: 1, page: 1 }
  });
