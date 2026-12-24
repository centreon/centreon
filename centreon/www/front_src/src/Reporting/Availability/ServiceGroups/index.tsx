import type { ReactElement } from 'react';

import { serviceGroupsEndpoint } from '../api/endpoints';
import MembersListing from '../Members/MembersListing';
import GroupDetails from '../Report/GroupDetails';
import ResourceReport from '../Report/ResourceReport';

// The availability of the average service of a group, and of each of its
// services.
const ServiceGroupsPage = (): ReactElement => (
  <ResourceReport
    collectionEndpoint={serviceGroupsEndpoint}
    details={(report) => <GroupDetails {...report} />}
    type="serviceGroup"
  >
    {(_, endpoint) => (
      <MembersListing
        endpoint={`${endpoint}/services`}
        type="service"
        withHost
      />
    )}
  </ResourceReport>
);

export default ServiceGroupsPage;
