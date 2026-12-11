import type { PerformanceData, PerformanceMetric } from '../models';

/** The index of the time closest to the given one, by binary search among times in ascending order. */
const closestIndex = (times: Array<number>, time: number): number => {
  let low = 0;
  let high = times.length - 1;
  while (low < high) {
    const middle = Math.floor((low + high) / 2);
    if (times[middle] < time) {
      low = middle + 1;
    } else {
      high = middle;
    }
  }

  return low > 0 && time - times[low - 1] < times[low] - time ? low - 1 : low;
};

/**
 * Merges the lines, sampled at their own interval, and the bars, sampled at a coarser one, into one PerformanceData.
 * LineChart has a single time axis, so the axis of the lines is kept and each bar is placed at the line time closest
 * to the middle of its interval, the other slots of the bar series being null. The curves keep the order the user
 * picked them in. Either side alone is returned as is.
 */
export const mergeSampledData = ({
  lines,
  bars,
  metricIds
}: {
  bars?: PerformanceData;
  lines?: PerformanceData;
  metricIds: Array<number>;
}): PerformanceData | undefined => {
  if (!lines || lines.times.length === 0) {
    return bars;
  }
  if (!bars) {
    return lines;
  }

  const lineTimes = lines.times.map((time) => Date.parse(time));
  const lineStep =
    lineTimes.length > 1
      ? lineTimes[1] - lineTimes[0]
      : Number.POSITIVE_INFINITY;
  const halfBar = ((bars.step ?? 0) * 1000) / 2;
  const first = lineTimes[0] - lineStep;
  const last = lineTimes[lineTimes.length - 1] + lineStep;

  const positions = bars.times.map((time) => {
    const middle = Date.parse(time) + halfBar;

    // a bar whose middle falls more than a step outside the lines has no slot to go to: it is not drawn
    return middle < first || middle > last
      ? null
      : closestIndex(lineTimes, middle);
  });

  const barMetrics = bars.metrics.map((metric) => {
    const data: Array<number | null> = lineTimes.map(() => null);
    metric.data.forEach((value, index) => {
      const position = positions[index];
      if (position !== null && position !== undefined) {
        data[position] = value;
      }
    });

    return { ...metric, data };
  });

  const order = (metricId: number): number => metricIds.indexOf(metricId);

  return {
    ...lines,
    metrics: [...lines.metrics, ...barMetrics].sort(
      (left, right) => order(left.metric_id) - order(right.metric_id)
    )
  };
};

/**
 * The selected metrics the response has no series for, as the API leaves out a metric with no data stored yet, to
 * tell the user rather than leave them looking for a curve.
 */
export const getMetricsWithoutData = (
  metrics: Array<PerformanceMetric>,
  data?: PerformanceData
): Array<PerformanceMetric> =>
  data
    ? metrics.filter(
        ({ id }) => !data.metrics.some(({ metric_id }) => metric_id === id)
      )
    : [];
