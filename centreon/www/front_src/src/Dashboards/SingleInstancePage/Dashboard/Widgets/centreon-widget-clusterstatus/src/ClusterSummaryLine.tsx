import { Typography } from '@mui/material';

import { Fragment, type ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { staleMarkerClasses } from './appearanceClasses';
import type { ClusterSummary, Severity } from './models';
import { severityLabels } from './statusLabels';
import {
  labelHostCount,
  labelHostsOnStoppedPoller,
  labelNotShownCount,
  labelStatusCount
} from './translatedLabels';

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
    <>
      <Typography className="text-text-secondary" variant="caption">
        {parts.map((part, index) => (
          <Fragment key={part}>
            {index > 0 && <span aria-hidden> · </span>}
            <span>{part}</span>
          </Fragment>
        ))}
      </Typography>
      {/* Hosts on a stopped poller still count above under their last colour: this line says it may be out of date. */}
      {summary.hostsOnStoppedPoller > 0 && (
        <Typography
          className="flex items-center gap-1.5 text-text-primary"
          variant="caption"
        >
          <span aria-hidden className={`shrink-0 ${staleMarkerClasses}`} />
          {t(labelHostsOnStoppedPoller, {
            count: summary.hostsOnStoppedPoller
          })}
        </Typography>
      )}
    </>
  );
};

export default ClusterSummaryLine;
