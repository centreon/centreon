import type { ReactElement } from 'react';

import AllowedReport from '../Report/AllowedReport';
import HostsPage from './HostsPage';

const Hosts = (): ReactElement => (
  <AllowedReport type="host">
    <HostsPage />
  </AllowedReport>
);

export default Hosts;
