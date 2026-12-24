import type { ReactElement } from 'react';
import { Navigate } from 'react-router';

import NotAllowedPage from '../../FallbackPages/NotAllowedPage';
import { useReportLinks } from './hooks/useReportLinks';
import { useReportSearchParams } from './hooks/useReportSearchParams';
import { reportTypes } from './reportTypes';

// Reporting > Availability, the only entry of the menu: opens the first type
// of report the user may open.
const AvailabilityPage = (): ReactElement => {
  const { period } = useReportSearchParams();
  const { getLink } = useReportLinks(period);
  const link = reportTypes
    .map((type) => getLink(type, {}))
    .find((typeLink) => typeLink !== null);

  return link ? <Navigate replace to={link} /> : <NotAllowedPage />;
};

export default AvailabilityPage;
