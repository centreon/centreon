import { withSeriesStyle } from '../Display/display';
import { defaultDisplay, type GraphDisplay } from '../Display/models';
import { getSavedGraphPeriod, toSavedGraphPayload } from './savedGraphState';

const display: GraphDisplay = {
  ...withSeriesStyle(
    withSeriesStyle(
      {
        ...defaultDisplay,
        aggregation: 'max',
        barInterval: '15m',
        curve: 'step',
        interval: '1h',
        showThresholds: true,
        type: 'area'
      },
      12,
      { type: 'bar' }
    ),
    99,
    { type: 'line' }
  )
};

describe('toSavedGraphPayload', () => {
  it('keeps every setting of the chart', () => {
    expect(
      toSavedGraphPayload({
        display,
        metricIds: [12, 11],
        name: 'Latency',
        period: {
          end: '2026-12-11T10:00:00.000Z',
          id: 'last_7_days',
          start: '2026-12-04T10:00:00.000Z'
        }
      })
    ).toEqual({
      custom_period: null,
      display: {
        aggregation: 'max',
        bar_interval: '15m',
        curve: 'step',
        interval: '1h',
        // the curve no longer in the graph is left out
        series: [{ curve: 'step', metric_id: 12, type: 'bar' }],
        show_thresholds: true,
        type: 'area'
      },
      metric_ids: [12, 11],
      name: 'Latency',
      time_period: 'last_7_days'
    });
  });

  it('keeps a custom or zoomed range as it is', () => {
    const payload = toSavedGraphPayload({
      display: defaultDisplay,
      metricIds: [1],
      name: 'Incident',
      period: {
        end: '2026-12-10T14:30:00.000Z',
        id: null,
        start: '2026-12-10T13:00:00.000Z'
      }
    });

    expect(payload.time_period).toBeNull();
    expect(payload.custom_period).toEqual({
      end: '2026-12-10T14:30:00.000Z',
      start: '2026-12-10T13:00:00.000Z'
    });
  });
});

describe('getSavedGraphPeriod', () => {
  const now = new Date('2026-12-11T10:00:00.000Z');

  it('opens a fixed range as it was saved', () => {
    expect(
      getSavedGraphPeriod(
        {
          customPeriod: {
            end: '2026-12-10T14:30:00+00:00',
            start: '2026-12-10T13:00:00+00:00'
          },
          timePeriod: null
        },
        now
      )
    ).toEqual({
      end: '2026-12-10T14:30:00+00:00',
      id: null,
      start: '2026-12-10T13:00:00+00:00'
    });
  });

  it('opens a relative period as of now', () => {
    expect(
      getSavedGraphPeriod(
        { customPeriod: null, timePeriod: 'last_7_days' },
        now
      )
    ).toEqual({
      end: '2026-12-11T10:00:00.000Z',
      id: 'last_7_days',
      start: '2026-12-04T10:00:00.000Z'
    });
  });
});
