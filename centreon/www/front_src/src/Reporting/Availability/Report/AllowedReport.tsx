import type { ReactElement } from 'react';

import NotAllowedPage from '../../../FallbackPages/NotAllowedPage';
import { useReportLinks } from '../hooks/useReportLinks';
import { useReportSearchParams } from '../hooks/useReportSearchParams';
import type { ReportType } from '../models';

// A report of a type the user may open. The router allows every address below
// the one of the menu entry: the rights are those of each type.
const AllowedReport = ({
  children,
  type
}: {
  children: ReactElement;
  type: ReportType;
}): ReactElement => {
  const { period } = useReportSearchParams();
  const { getLink } = useReportLinks(period);

  return getLink(type, {}) === null ? <NotAllowedPage /> : children;
};

export default AllowedReport;
