import type { ReactElement } from 'react';

import AllowedReport from '../Report/AllowedReport';
import ServicesPage from './ServicesPage';

const Services = (): ReactElement => (
  <AllowedReport type="service">
    <ServicesPage />
  </AllowedReport>
);

export default Services;
