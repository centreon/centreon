import type { PerformanceData, PerformanceDataMetric } from '../models';
import { mergeSampledData } from './mergeSampledData';

const metric = (
  metricId: number,
  data: Array<number | null>
): PerformanceDataMetric =>
  ({ data, metric_id: metricId }) as PerformanceDataMetric;

const minutes = (count: number): string =>
  new Date(Date.UTC(2026, 11, 11, 10, 0) + count * 60_000).toISOString();

// lines every 5 minutes from 10:00 to 11:55
const lines: PerformanceData = {
  base: 1000,
  metrics: [
    metric(
      1,
      Array.from({ length: 24 }, (_, index) => index)
    )
  ],
  step: 300,
  times: Array.from({ length: 24 }, (_, index) => minutes(index * 5))
};

// bars per hour, starting at 9:00, 10:00 and 11:00
const bars: PerformanceData = {
  base: 1000,
  metrics: [metric(2, [7, 8, 9])],
  step: 3_600,
  times: [minutes(-60), minutes(0), minutes(60)]
};

describe('mergeSampledData', () => {
  it('places each bar at the time of the lines closest to the middle of its interval', () => {
    const merged = mergeSampledData({ bars, lines, metricIds: [1, 2] });
    const barData = merged?.metrics[1].data ?? [];

    expect(merged?.times).toEqual(lines.times);
    expect(merged?.metrics[0].data).toEqual(lines.metrics[0].data);
    // 10:30 and 11:30; the 9:00 interval ends before the lines start
    expect(barData[6]).toBe(8);
    expect(barData[18]).toBe(9);
    expect(barData.filter((value) => value !== null)).toEqual([8, 9]);
  });

  it('keeps the curves in the order they were picked in', () => {
    const merged = mergeSampledData({ bars, lines, metricIds: [2, 1] });

    expect(merged?.metrics.map(({ metric_id }) => metric_id)).toEqual([2, 1]);
  });

  it('draws the bars alone when there are no lines', () => {
    expect(mergeSampledData({ bars, metricIds: [2] })).toBe(bars);
  });
});
