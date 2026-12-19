import { Typography } from '@mui/material';

import { EllipsisTypography } from '@centreon/ui';

import { type ReactElement, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import ClusterStateBadge from './ClusterStateBadge';
import ClusterSummaryLine from './ClusterSummaryLine';
import HostSquare from './HostSquare';
import { getClusterSummary, getHostAppearance, sortHosts } from './health';
import MoreHostsLink from './MoreHostsLink';
import type { HostGroupHealth, SortBy } from './models';
import { labelNoHostToDisplay } from './translatedLabels';

interface Props {
  criticalThreshold?: number;
  degradedThreshold?: number;
  hostGroup: HostGroupHealth;
  ignoreHandledProblems: boolean;
  isFromPreview?: boolean;
  sortBy: SortBy;
  squareSizeClassName: string;
}

const Cluster = ({
  hostGroup,
  ignoreHandledProblems,
  sortBy,
  degradedThreshold,
  criticalThreshold,
  squareSizeClassName,
  isFromPreview
}: Props): ReactElement => {
  const { t } = useTranslation();

  const summary = useMemo(
    () =>
      getClusterSummary({
        criticalThreshold,
        degradedThreshold,
        hosts: hostGroup.hosts,
        ignoreHandledProblems,
        totalHosts: hostGroup.totalHosts
      }),
    [hostGroup, ignoreHandledProblems, degradedThreshold, criticalThreshold]
  );

  const hosts = useMemo(
    () =>
      sortHosts({ hosts: hostGroup.hosts, ignoreHandledProblems, sortBy }).map(
        (host) => ({
          appearance: getHostAppearance({ host, ignoreHandledProblems }),
          host
        })
      ),
    [hostGroup, ignoreHandledProblems, sortBy]
  );

  return (
    <section
      aria-label={hostGroup.name}
      className="flex flex-col gap-1 rounded-sm border border-divider border-solid p-2"
    >
      <div className="flex items-center justify-between gap-2">
        <EllipsisTypography variant="subtitle2">
          {hostGroup.name}
        </EllipsisTypography>
        <ClusterStateBadge state={summary.state} />
      </div>
      <ClusterSummaryLine summary={summary} />
      {hosts.length === 0 ? (
        <Typography className="text-text-secondary" variant="caption">
          {t(labelNoHostToDisplay)}
        </Typography>
      ) : (
        <ul className="m-0 flex list-none flex-wrap gap-1 p-0">
          {hosts.map(({ host, appearance }) => (
            <HostSquare
              appearance={appearance}
              host={host}
              isFromPreview={isFromPreview}
              key={host.id}
              sizeClassName={squareSizeClassName}
            />
          ))}
          {summary.notShown > 0 && (
            <MoreHostsLink
              count={summary.notShown}
              hostGroup={hostGroup}
              isFromPreview={isFromPreview}
            />
          )}
        </ul>
      )}
    </section>
  );
};

export default Cluster;
