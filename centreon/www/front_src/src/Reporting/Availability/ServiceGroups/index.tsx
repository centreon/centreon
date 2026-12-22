import type { ReactElement } from 'react';

import AllowedReport from '../Report/AllowedReport';
import ServiceGroupsPage from './ServiceGroupsPage';

const ServiceGroups = (): ReactElement => (
  <AllowedReport type="serviceGroup">
    <ServiceGroupsPage />
  </AllowedReport>
);

export default ServiceGroups;
