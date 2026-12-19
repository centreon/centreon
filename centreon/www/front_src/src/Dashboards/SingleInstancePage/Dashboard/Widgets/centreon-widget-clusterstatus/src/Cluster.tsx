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
  // Links to Resources Status, never in the preview nor on a public page.
  hasLinks: boolean;
  sortBy: SortBy;
  squareSizeClassName: string;
}

const Cluster = ({
  hostGroup,
  sortBy,
  degradedThreshold,
  criticalThreshold,
  squareSizeClassName,
  hasLinks
}: Props): ReactElement => {
  const { t } = useTranslation();

  const summary = useMemo(
    () =>
      getClusterSummary({ criticalThreshold, degradedThreshold, hostGroup }),
    [hostGroup, degradedThreshold, criticalThreshold]
  );

  const hosts = useMemo(
    () =>
      sortHosts({ hosts: hostGroup.hosts, sortBy }).map((host) => ({
        appearance: getHostAppearance(host),
        host
      })),
    [hostGroup, sortBy]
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
              hasLinks={hasLinks}
              host={host}
              key={host.id}
              sizeClassName={squareSizeClassName}
            />
          ))}
          {summary.notShown > 0 && (
            <MoreHostsLink
              count={summary.notShown}
              hasLinks={hasLinks}
              hostGroup={hostGroup}
            />
          )}
        </ul>
      )}
    </section>
  );
};

export default Cluster;
