import { LoadingSkeleton } from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { Report } from '../models';
import {
  labelReportLoadFailed,
  labelResourceNotFound,
  labelRetry
} from '../translatedLabels';
import Message from './Message';

interface Props {
  children: (report: Report) => ReactElement;
  data?: Report;
  hasFailed: boolean;
  isFetching: boolean;
  isNotFound: boolean;
  refetch: () => void;
}

// A report once loaded; while it loads, or why it does not show.
const ReportState = ({
  children,
  data,
  hasFailed,
  isFetching,
  isNotFound,
  refetch
}: Props): ReactElement => {
  const { t } = useTranslation();

  if (isNotFound) {
    return <Message isAlert message={t(labelResourceNotFound)} />;
  }

  if (hasFailed && !isFetching) {
    return (
      <Message isAlert message={t(labelReportLoadFailed)}>
        <Button onClick={refetch} size="small" variant="secondary">
          {t(labelRetry)}
        </Button>
      </Message>
    );
  }

  if (data === undefined) {
    return <LoadingSkeleton height={240} variant="rectangular" />;
  }

  return children(data);
};

export default ReportState;
