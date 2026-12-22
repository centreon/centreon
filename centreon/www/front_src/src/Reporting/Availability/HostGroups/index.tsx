import type { ReactElement } from 'react';

import { hostGroupsEndpoint } from '../api/endpoints';
import MembersListing from '../Members/MembersListing';
import GroupDetails from '../Report/GroupDetails';
import ResourceReport from '../Report/ResourceReport';

// The availability of the average host of a group, and of each of its hosts.
const HostGroupsPage = (): ReactElement => (
  <ResourceReport
    collectionEndpoint={hostGroupsEndpoint}
    details={(report) => <GroupDetails {...report} />}
    type="hostGroup"
  >
    {(_, endpoint) => (
      <MembersListing endpoint={`${endpoint}/hosts`} type="host" />
    )}
  </ResourceReport>
);

export default HostGroupsPage;
