import { useCallback, useMemo, useState } from 'react';

import type { PerformanceMetric } from '../models';

interface DroppedMetrics {
  /** Leaves the given metrics out from now on; pass it as `onMissingMetrics` to useDisplayedChartData. */
  drop: (ids: Array<number>) => void;
  /** Whether some metrics were left out, for the chart to say so. */
  hasDropped: boolean;
  /** The metrics still drawn. */
  metrics: Array<PerformanceMetric>;
}

/**
 * The metrics of a chart that is not the page's selection, less those the API no longer serves (deleted, or no longer
 * granted): the API refuses the whole request for one of them, so they are left out for the others to be drawn.
 */
const useDroppedMetrics = (
  metrics: Array<PerformanceMetric>
): DroppedMetrics => {
  const [droppedIds, setDroppedIds] = useState<Array<number>>([]);

  const kept = useMemo(
    () => metrics.filter(({ id }) => !droppedIds.includes(id)),
    [metrics, droppedIds]
  );

  const drop = useCallback((ids: Array<number>): void => {
    setDroppedIds((current) => {
      const added = ids.filter((id) => !current.includes(id));

      return added.length === 0 ? current : [...current, ...added];
    });
  }, []);

  return { drop, hasDropped: droppedIds.length > 0, metrics: kept };
};

export default useDroppedMetrics;
