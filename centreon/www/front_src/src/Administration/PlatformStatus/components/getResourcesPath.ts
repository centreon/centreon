import routeMap from '../../../reactRoutes/routeMap';
import type { Poller } from '../models';

// Resources Status, on the hosts and services of the poller.
export const getResourcesPath = ({
  id,
  name
}: Pick<Poller, 'id' | 'name'>): string => {
  const filter = {
    criterias: [
      { name: 'resource_types', value: [] },
      { name: 'states', value: [] },
      { name: 'statuses', value: [] },
      { name: 'monitoring_servers', value: [{ id, name }] },
      { name: 'search', value: '' }
    ]
  };

  return `${routeMap.resources}?filter=${encodeURIComponent(JSON.stringify(filter))}&fromTopCounter=true`;
};
