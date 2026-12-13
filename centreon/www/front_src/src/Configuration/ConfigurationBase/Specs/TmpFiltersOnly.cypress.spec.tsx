import { ResourceType } from '../../models';
import Filters from './Configuration.Filters';

[ResourceType.Host, ResourceType.HostGroup].forEach((resourceType) => {
  describe(`Configuration: ${resourceType}: `, () => {
    Filters(resourceType);
  });
});
