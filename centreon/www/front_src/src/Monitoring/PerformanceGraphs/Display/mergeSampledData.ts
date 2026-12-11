import type { PerformanceData, PerformanceMetric } from '../models';

/** The index of the time closest to the given one, among times in ascending order. */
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
 * One chart out of the lines, drawn at their own interval, and the bars, drawn at a coarser one: the chart shares
 * one time axis between its curves, so each bar is placed at the time of the lines closest to the middle of its
 * interval, and the curves keep the order the user picked them in.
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

    // an interval whose middle is off the period of the lines is not drawn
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

/** The metrics drawn that the chart has no series for: no data is stored for them yet. */
export const getMetricsWithoutData = (
  metrics: Array<PerformanceMetric>,
  data?: PerformanceData
): Array<PerformanceMetric> =>
  data
    ? metrics.filter(
        ({ id }) => !data.metrics.some(({ metric_id }) => metric_id === id)
      )
    : [];
