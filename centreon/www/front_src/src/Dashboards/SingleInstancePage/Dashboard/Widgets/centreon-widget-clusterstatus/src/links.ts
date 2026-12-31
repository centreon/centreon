import { getResourcesUrl } from '../../utils';

interface NamedResource {
  id: number;
  name: string;
}

// Resources Status filtered on the host and its services, the host's details
// open, as the other widgets link to a resource.
export const getHostUrl = ({ id, name }: NamedResource): string =>
  getResourcesUrl({
    allResources: [{ resources: [{ id, name }], resourceType: 'host' }],
    isForOneResource: true,
    resource: { id, type: 'host', uuid: `h${id}` },
    states: [],
    statuses: [],
    type: 'all'
  });

// Resources Status filtered on the hosts of the host group.
export const getHostGroupHostsUrl = ({ id, name }: NamedResource): string =>
  getResourcesUrl({
    allResources: [{ resources: [{ id, name }], resourceType: 'host-group' }],
    isForOneResource: false,
    states: [],
    statuses: [],
    type: 'host'
  });
