import type { PerformanceData, PerformanceDataMetric } from '../models';
import {
  fallbackColors,
  getChartTitle,
  getThresholds,
  toLineChartData
} from './toLineChartData';

// Shaped as the API sends it: the fields that are null are left out.
const metric = (
  overrides: Partial<PerformanceDataMetric> = {}
): PerformanceDataMetric => ({
  average_value: 1,
  data: [1, null, 2],
  ds_data: {
    ds_filled: false,
    ds_invert: false,
    ds_stack: false,
    ds_transparency: 80
  },
  host_id: 1,
  host_name: 'srv-db-01',
  last_value: 2,
  legend: 'rta',
  maximum_value: 2,
  metric: 'rta',
  metric_id: 10,
  minimum_value: 1,
  service_id: 5,
  service_name: 'Ping',
  unit: 'ms',
  ...overrides
});

const performanceData = (
  metrics: Array<PerformanceDataMetric>
): PerformanceData => ({
  base: 1000,
  metrics,
  times: [
    '2026-12-09T08:00:00+00:00',
    '2026-12-09T08:05:00+00:00',
    '2026-12-09T08:10:00+00:00'
  ]
});

describe('toLineChartData', () => {
  it('keeps the curve template colour, and gives the others a fallback one in order', () => {
    const data = toLineChartData(
      performanceData([
        metric({ ds_data: { ...metric().ds_data, ds_color_line: '#123456' } }),
        metric({ metric_id: 11 }),
        metric({ metric_id: 12 })
      ])
    );

    expect(data.metrics.map(({ ds_data }) => ds_data.ds_color_line)).toEqual([
      '#123456',
      fallbackColors[1],
      fallbackColors[2]
    ]);
  });

  it('names curves by metric alone when they come from one service', () => {
    const data = toLineChartData(
      performanceData([
        metric(),
        metric({ legend: 'pl', metric: 'pl', metric_id: 11 })
      ])
    );

    expect(data.metrics.map(({ legend }) => legend)).toEqual(['rta', 'pl']);
  });

  it('prefixes the host and the service name only when the chart mixes them', () => {
    const sameHost = toLineChartData(
      performanceData([
        metric(),
        metric({ metric_id: 11, service_id: 6, service_name: 'Disk' })
      ])
    );
    const twoHosts = toLineChartData(
      performanceData([
        metric(),
        metric({ host_id: 2, host_name: 'srv-web-01', metric_id: 11 })
      ])
    );

    // the metric name, not the curve legend, once prefixed
    expect(sameHost.metrics.map(({ legend }) => legend)).toEqual([
      'Ping: rta',
      'Disk: rta'
    ]);
    expect(twoHosts.metrics.map(({ legend }) => legend)).toEqual([
      'srv-db-01: rta',
      'srv-web-01: rta'
    ]);
  });

  it('converts the curve flags to what the chart reads', () => {
    const [converted] = toLineChartData(
      performanceData([
        metric({
          ds_data: {
            ...metric().ds_data,
            ds_invert: true,
            ds_order: 2,
            ds_stack: true
          }
        })
      ])
    ).metrics;

    expect(converted.ds_data.ds_invert).toBe('1');
    expect(converted.ds_data.ds_order).toBe('2');
    expect(converted.ds_data.ds_stack).toBe(true);
  });
});

describe('getChartTitle', () => {
  it('names the service when every curve comes from it, and nothing otherwise', () => {
    expect(
      getChartTitle(performanceData([metric(), metric({ metric_id: 11 })]))
    ).toBe('srv-db-01 · Ping');
    expect(
      getChartTitle(
        performanceData([
          metric(),
          metric({ host_name: 'other', metric_id: 11 })
        ])
      )
    ).toBeUndefined();
  });
});

describe('getThresholds', () => {
  const labels = { critical: 'Critical', warning: 'Warning' };

  it('draws the thresholds of a single curve', () => {
    expect(
      getThresholds(
        performanceData([
          metric({ critical_high_threshold: 400, warning_high_threshold: 200 })
        ]),
        labels
      )
    ).toEqual({
      critical: [{ label: 'Critical', value: 400 }],
      enabled: true,
      warning: [{ label: 'Warning', value: 200 }]
    });
  });

  it('draws none for several curves, or a curve without thresholds', () => {
    expect(
      getThresholds(
        performanceData([
          metric({ warning_high_threshold: 1 }),
          metric({ metric_id: 11 })
        ]),
        labels
      )
    ).toBeUndefined();
    expect(getThresholds(performanceData([metric()]), labels)).toBeUndefined();
  });
});

describe('fields the API leaves out', () => {
  it('draws only the thresholds that are set', () => {
    expect(
      getThresholds(
        performanceData([
          metric({ critical_high_threshold: 400, warning_high_threshold: 200 })
        ]),
        { critical: 'Critical', warning: 'Warning' }
      )
    ).toEqual({
      critical: [{ label: 'Critical', value: 400 }],
      enabled: true,
      warning: [{ label: 'Warning', value: 200 }]
    });
  });

  it('gives them as null to the chart', () => {
    const [line] = toLineChartData(performanceData([metric()])).metrics;

    expect(line.ds_data?.ds_order).toBeNull();
    expect(line.ds_data?.ds_legend).toBeNull();
    expect(line.warning_low_threshold).toBeNull();
    expect(line.minimum_value).toBe(1);
  });
});
