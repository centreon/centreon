import { savedGraphDecoder } from './decoders';

const display = {
  aggregation: 'max',
  bar_interval: 'auto',
  curve: 'natural',
  interval: '1h',
  series: [{ curve: 'step', metric_id: 12, type: 'bar' }],
  show_thresholds: true,
  type: 'line'
};

describe('savedGraphDecoder', () => {
  it('reads a graph saved on a relative period, as the API sends it', async () => {
    const graph = await savedGraphDecoder.decodeToPromise({
      display,
      id: 3,
      metric_ids: [12, 13],
      name: 'Latency',
      time_period: 'last_7_days'
    });

    expect(graph).toEqual({
      display: {
        aggregation: 'max',
        barInterval: 'auto',
        curve: 'natural',
        interval: '1h',
        series: [{ curve: 'step', metricId: 12, type: 'bar' }],
        showThresholds: true,
        type: 'line'
      },
      id: 3,
      metricIds: [12, 13],
      name: 'Latency',
      period: { id: 'last_7_days', kind: 'relative' }
    });
  });

  it('reads a fixed range, and the values the API leaves out', async () => {
    const graph = await savedGraphDecoder.decodeToPromise({
      custom_period: {
        end: '2026-12-10T14:30:00+00:00',
        start: '2026-12-10T13:00:00+00:00'
      },
      id: 4,
      metric_ids: [12],
      name: 'Incident'
    });

    expect(graph.period).toEqual({
      end: '2026-12-10T14:30:00+00:00',
      kind: 'range',
      start: '2026-12-10T13:00:00+00:00'
    });
    expect(graph.display).toBeNull();
  });

  it('fails on a display that is there but malformed', async () => {
    await expect(
      savedGraphDecoder.decodeToPromise({
        display: { ...display, type: 'pie' },
        id: 5,
        metric_ids: [12],
        name: 'Broken'
      })
    ).rejects.toBeDefined();
  });
});
