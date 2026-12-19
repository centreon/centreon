import { Typography } from '@mui/material';

import { Fragment, type ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { ClusterSummary, Severity } from './models';
import { severityLabels } from './statusLabels';
import {
  labelHostCount,
  labelNotShownCount,
  labelStatusCount
} from './translatedLabels';

// The order of the statuses in the line, healthy first.
const severities: Array<Severity> = [
  'ok',
  'warning',
  'critical',
  'unknown',
  'pending'
];

const ClusterSummaryLine = ({
  summary
}: {
  summary: ClusterSummary;
}): ReactElement => {
  const { t } = useTranslation();

  const parts = [
    t(labelHostCount, { count: summary.total }),
    ...severities
      .filter((severity) => summary.counts[severity] > 0)
      .map((severity) =>
        t(labelStatusCount, {
          count: summary.counts[severity],
          status: t(severityLabels[severity])
        })
      ),
    ...(summary.notShown > 0
      ? [t(labelNotShownCount, { count: summary.notShown })]
      : [])
  ];

  return (
    <Typography className="text-text-secondary" variant="caption">
      {parts.map((part, index) => (
        <Fragment key={part}>
          {index > 0 && <span aria-hidden> · </span>}
          <span>{part}</span>
        </Fragment>
      ))}
    </Typography>
  );
};

export default ClusterSummaryLine;
