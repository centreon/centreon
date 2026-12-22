import { LoadingSkeleton } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { Report } from '../models';
import {
  labelReportLoadFailed,
  labelResourceNotFound
} from '../translatedLabels';
import LoadFailure from './LoadFailure';
import Message from './Message';

interface Props {
  children: (report: Report) => ReactElement;
  data?: Report;
  hasFailed: boolean;
  isNotFound: boolean;
  refetch: () => void;
}

// A report once loaded; while it loads, or why it does not show.
const ReportState = ({
  children,
  data,
  hasFailed,
  isNotFound,
  refetch
}: Props): ReactElement => {
  const { t } = useTranslation();

  if (isNotFound) {
    return <Message isAlert message={t(labelResourceNotFound)} />;
  }

  if (hasFailed) {
    return <LoadFailure message={labelReportLoadFailed} retry={refetch} />;
  }

  if (data === undefined) {
    // as tall as the summary, so that the page does not jump once it shows
    return <LoadingSkeleton className="rounded-lg" height={330} />;
  }

  return children(data);
};

export default ReportState;
