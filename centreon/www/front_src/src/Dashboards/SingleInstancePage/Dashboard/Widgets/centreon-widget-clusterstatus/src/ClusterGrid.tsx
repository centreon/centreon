import { type ReactElement, useMemo } from 'react';

import Cluster from './Cluster';
import { squareSizeClasses } from './layout';
import type { HostGroupHealth, SortBy } from './models';
import { useClusterLayout } from './useClusterLayout';

interface Props {
  criticalThreshold?: number;
  degradedThreshold?: number;
  hasLinks: boolean;
  hostGroups: Array<HostGroupHealth>;
  isStale: boolean;
  sortBy: SortBy;
}

// Fades the last row out, so that a cut row reads as more to scroll to.
const fadeBelowClasses =
  '[mask-image:linear-gradient(to_bottom,#000_calc(100%-2rem),transparent)]';

// The clusters fill the space the widget has: as many columns and squares as
// large as fit, the cards stretched to its bottom. It scrolls only when even
// the smallest squares do not fit.
const ClusterGrid = ({
  criticalThreshold,
  degradedThreshold,
  hasLinks,
  hostGroups,
  isStale,
  sortBy
}: Props): ReactElement => {
  const clusters = useMemo(
    () =>
      hostGroups.map(({ hosts, hostsOnStoppedPoller, totalHosts }) => ({
        hasMoreHosts: totalHosts > hosts.length,
        hasStoppedPollerLine: hostsOnStoppedPoller > 0,
        squareCount: hosts.length
      })),
    [hostGroups]
  );
  const { columns, hasHiddenBelow, onScroll, ref, squareSize } =
    useClusterLayout(clusters);

  return (
    <div
      className={`grid min-h-0 flex-1 gap-2 overflow-y-auto ${isStale ? 'opacity-60' : ''} ${hasHiddenBelow ? fadeBelowClasses : ''}`}
      data-columns={columns}
      data-hidden-below={hasHiddenBelow}
      data-square-size={squareSize}
      data-stale={isStale}
      data-testid="cluster-status-grid"
      onScroll={onScroll}
      ref={ref}
      style={{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }}
    >
      {hostGroups.map((hostGroup) => (
        <Cluster
          criticalThreshold={criticalThreshold}
          degradedThreshold={degradedThreshold}
          hasLinks={hasLinks}
          hostGroup={hostGroup}
          key={hostGroup.id}
          sortBy={sortBy}
          squareSizeClassName={squareSizeClasses[squareSize]}
        />
      ))}
    </div>
  );
};

export default ClusterGrid;
