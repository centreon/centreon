import type { ReactElement } from 'react';

import AllowedReport from '../Report/AllowedReport';
import HostGroupsPage from './HostGroupsPage';

const HostGroups = (): ReactElement => (
  <AllowedReport type="hostGroup">
    <HostGroupsPage />
  </AllowedReport>
);

export default HostGroups;
