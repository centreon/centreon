import type { LineChartData, Metric } from '@centreon/ui';

import {
  applyDisplay,
  forMetrics,
  getBarInterval,
  getBarPadding,
  getBarSamplingInterval,
  getBarsPerStep,
  getIntervalAvailability,
  getLineInterval,
  getMainType,
  getMaxBars,
  withSeriesStyle
} from './display';
import {
  defaultDisplay,
  fixedIntervals,
  type GraphDisplay,
  intervalSeconds
} from './models';

const hour = 3_600;
const day = 24 * hour;

const metric = (metricId: number, overrides: Partial<Metric> = {}): Metric =>
  ({
    average_value: null,
    data: [1, 2],
    ds_data: {
      ds_color_area: '#000',
      ds_color_line: '#000',
      ds_filled: true,
      ds_invert: null,
      ds_legend: null,
      ds_order: '7',
      ds_stack: true,
      ds_transparency: 80
    },
    legend: `m${metricId}`,
    maximum_value: null,
    metric: `m${metricId}`,
    metric_id: metricId,
    minimum_value: null,
    unit: '%',
    ...overrides
  }) as Metric;

const chart = (...ids: Array<number>): LineChartData =>
  ({
    global: { base: 1000, title: '' },
    metrics: ids.map((id) => metric(id)),
    times: ['2026-12-11T00:00:00Z', '2026-12-11T00:05:00Z']
  }) as LineChartData;

describe('getMaxBars', () => {
  it('fits a bar every 6 pixels of the chart, between 40 and 400', () => {
    expect(getMaxBars(2560)).toBe(353);
    expect(getMaxBars(1440)).toBe(166);
    expect(getMaxBars(800)).toBe(60);
    expect(getMaxBars(500)).toBe(40);
    expect(getMaxBars(4000)).toBe(400);
  });
});

describe('getBarInterval', () => {
  it('takes the finest interval the chart has room for', () => {
    // a wide screen
    expect(getBarInterval(day, 353)).toBe('5m');
    expect(getBarInterval(7 * day, 353)).toBe('30m');
    expect(getBarInterval(31 * day, 353)).toBe('3h');
    expect(getBarInterval(365 * day, 353)).toBe('1w');
    // a laptop
    expect(getBarInterval(day, 166)).toBe('15m');
    expect(getBarInterval(6 * hour, 166)).toBe('5m');
  });
});

describe('getLineInterval', () => {
  it('draws lines as stored unless an interval that fits the period is chosen', () => {
    expect(getLineInterval(defaultDisplay, day)).toBe('auto');
    expect(getLineInterval({ ...defaultDisplay, interval: '1h' }, day)).toBe(
      '1h'
    );
    // a day is longer than half of 24 hours: as stored
    expect(getLineInterval({ ...defaultDisplay, interval: '1d' }, day)).toBe(
      'auto'
    );
  });

  it('is not changed by the interval of the bars', () => {
    const display = withSeriesStyle(
      { ...defaultDisplay, barInterval: '1h' },
      2,
      { type: 'bar' }
    );

    expect(getLineInterval(display, day)).toBe('auto');
  });
});

describe('getBarSamplingInterval', () => {
  it('fits the bars to the period unless an interval that fits it is chosen', () => {
    expect(getBarSamplingInterval(defaultDisplay, day, 100)).toBe('15m');
    expect(
      getBarSamplingInterval({ ...defaultDisplay, barInterval: '1h' }, day, 100)
    ).toBe('1h');
    // a week is longer than the period
    expect(
      getBarSamplingInterval({ ...defaultDisplay, barInterval: '1w' }, day, 100)
    ).toBe('15m');
  });
});

describe('getBarPadding', () => {
  it('keeps a bar at most 12 pixels wide', () => {
    // 7 steps of 100 pixels: a 12 pixel bar leaves 88% of each empty
    expect(
      getBarPadding({ barsPerStep: 1, chartWidth: 700, points: 7 })
    ).toBeCloseTo(0.88);
    // two curves side by side: 24 pixels
    expect(
      getBarPadding({ barsPerStep: 2, chartWidth: 700, points: 7 })
    ).toBeCloseTo(0.76);
  });

  it('never fills more than 80% of a narrow step', () => {
    expect(
      getBarPadding({ barsPerStep: 1, chartWidth: 600, points: 300 })
    ).toBe(0.2);
  });
});

describe('getBarsPerStep', () => {
  it('counts each bar curve, and the stacked bars as one', () => {
    const display = withSeriesStyle(
      withSeriesStyle({ ...defaultDisplay, type: 'stacked-bar' }, 1, {
        type: 'bar'
      }),
      2,
      { type: 'line' }
    );

    expect(getBarsPerStep(display, [1, 2, 3, 4])).toBe(2);
  });
});

describe('getIntervalAvailability', () => {
  it('refuses intervals giving thousands of points or less than two', () => {
    expect(getIntervalAvailability('5m', 365 * day)).toBe('tooFine');
    expect(getIntervalAvailability('1w', day)).toBe('tooCoarse');
    expect(getIntervalAvailability('1h', day)).toBe('available');
    expect(getIntervalAvailability('auto', day)).toBe('available');
  });
});

describe('withSeriesStyle', () => {
  it('overrides one curve and forgets the override once it matches the chart', () => {
    const lineChart: GraphDisplay = { ...defaultDisplay, type: 'line' };
    const withBar = withSeriesStyle(lineChart, 3, { type: 'bar' });

    expect(withBar.series).toEqual([
      { curve: 'natural', metricId: 3, type: 'bar' }
    ]);
    expect(withSeriesStyle(withBar, 3, { type: 'line' }).series).toEqual([]);
  });

  it('draws a curve of a template-styled chart as a line when only its shape changes', () => {
    expect(
      withSeriesStyle(defaultDisplay, 3, { curve: 'step' }).series
    ).toEqual([{ curve: 'step', metricId: 3, type: 'line' }]);
  });
});

describe('forMetrics', () => {
  it('drops the overrides of metrics no longer drawn', () => {
    const display = withSeriesStyle(
      withSeriesStyle(defaultDisplay, 1, { type: 'bar' }),
      2,
      { type: 'area' }
    );

    expect(forMetrics(display, [2]).series).toEqual([
      { curve: 'natural', metricId: 2, type: 'area' }
    ]);
  });
});

describe('applyDisplay', () => {
  it('leaves the curve templates as they are by default', () => {
    const data = chart(1);

    expect(applyDisplay(data, defaultDisplay).data.metrics[0]).toEqual(
      data.metrics[0]
    );
  });

  it('draws each curve as its style says', () => {
    const display = withSeriesStyle(
      withSeriesStyle({ ...defaultDisplay, type: 'line' }, 2, {
        type: 'stacked-bar'
      }),
      3,
      { type: 'area' }
    );

    const { data, lineStyle } = applyDisplay(chart(1, 2, 3), display);
    const [line, stackedBar, area] = data.metrics;

    expect(line.displayAs).toBe('line');
    expect(line.ds_data).toMatchObject({ ds_filled: false, ds_stack: false });
    expect(stackedBar.displayAs).toBe('bar');
    expect(stackedBar.ds_data).toMatchObject({ ds_order: '2', ds_stack: true });
    expect(area.displayAs).toBe('line');
    expect(area.ds_data).toMatchObject({ ds_filled: true, ds_stack: false });
    expect(lineStyle.map(({ metricId }) => metricId)).toEqual([1, 2, 3]);
  });
});

describe('getMainType', () => {
  it('tells the style most curves have, and whether they differ', () => {
    const display = withSeriesStyle({ ...defaultDisplay, type: 'bar' }, 3, {
      type: 'line'
    });

    expect(getMainType(display, [1, 2, 3])).toEqual({
      isMixed: true,
      type: 'bar'
    });
    expect(getMainType(display, [1, 2])).toEqual({
      isMixed: false,
      type: 'bar'
    });
  });
});

describe('fixedIntervals', () => {
  it('lists every interval, from the shortest to the longest', () => {
    expect([...fixedIntervals].sort()).toEqual(
      Object.keys(intervalSeconds).sort()
    );
    expect(fixedIntervals.map((interval) => intervalSeconds[interval])).toEqual(
      [...fixedIntervals.map((interval) => intervalSeconds[interval])].sort(
        (first, second) => first - second
      )
    );
  });
});
