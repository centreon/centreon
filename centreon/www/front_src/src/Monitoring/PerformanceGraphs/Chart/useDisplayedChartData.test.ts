import { renderHook } from '@testing-library/react-hooks';
import { createStore, Provider } from 'jotai';
import { createElement, type ReactNode } from 'react';

import { displayAtom, selectedMetricsAtom } from '../atoms';
import { withSeriesStyle } from '../Display/display';
import { defaultDisplay } from '../Display/models';
import type { PerformanceData, PerformanceMetric } from '../models';
import { labelMetricsRemoved } from '../translatedLabels';
import useDisplayedChartData from './useDisplayedChartData';

const showWarningMessage = jest.fn();
let answer: (endpoint: string) => {
  data?: PerformanceData;
  error?: { message: string; statusCode: number } | null;
  isFetching?: boolean;
};

// only what the hook and the modules it imports use: the package as a whole does not load in Jest
jest.mock('@centreon/ui', () => ({
  buildListingDecoder: () => ({}),
  buildListingEndpoint: () => '',
  useFetchQuery: ({
    getEndpoint,
    queryOptions
  }: {
    getEndpoint: () => string;
    queryOptions: { enabled: boolean };
  }) =>
    queryOptions.enabled
      ? {
          error: null,
          isFetching: false,
          isLoading: false,
          ...answer(getEndpoint())
        }
      : { data: undefined, error: null, isFetching: false, isLoading: false },
  useSnackbar: () => ({ showWarningMessage })
}));

jest.mock('react-i18next', () => ({
  useTranslation: () => ({ t: (label: string) => label })
}));

const selected = (id: number): PerformanceMetric => ({
  hostId: 1,
  hostName: 'web-01',
  id,
  name: `metric-${id}`,
  performanceServiceId: 1,
  serviceId: 1,
  serviceName: 'Ping',
  unit: 'ms'
});

const render = (
  display = defaultDisplay
): {
  result: { current: ReturnType<typeof useDisplayedChartData> };
  store: ReturnType<typeof createStore>;
} => {
  const store = createStore();
  store.set(selectedMetricsAtom, [selected(1), selected(2)]);
  store.set(displayAtom, display);
  const wrapper = ({ children }: { children: ReactNode }) =>
    createElement(Provider, { store }, children);

  const { result } = renderHook(
    () =>
      useDisplayedChartData({
        end: '2026-12-11T00:00:00.000Z',
        metricIds: [1, 2],
        start: '2026-12-10T00:00:00.000Z'
      }),
    { wrapper }
  );

  return { result, store };
};

describe('useDisplayedChartData', () => {
  beforeEach(() => {
    showWarningMessage.mockClear();
  });

  it('gives the reason a chart cannot be drawn, without spinning, and draws nothing', () => {
    answer = () => ({
      error: {
        message: 'The stored performance data could not be read.',
        statusCode: 503
      }
    });

    const { result } = render();

    expect(result.current.error).toBe(
      'The stored performance data could not be read.'
    );
    expect(result.current.isLoading).toBe(false);
    expect(result.current.chartData).toBeUndefined();
  });

  it('spins, with no error shown, while the request is asked again', () => {
    answer = () => ({
      error: { message: 'Bad gateway', statusCode: 502 },
      isFetching: true
    });

    const { result } = render();

    expect(result.current.error).toBeUndefined();
    expect(result.current.isLoading).toBe(true);
  });

  it('drops the metrics no longer available and tells it once, lines and bars alike', () => {
    answer = () => ({
      error: { message: '[metric_id] Metrics not found: 2.\n', statusCode: 422 }
    });

    // metric 2 as bars: lines and bars are two requests, both refused
    const { result, store } = render(
      withSeriesStyle(defaultDisplay, 2, { type: 'bar' })
    );

    expect(result.current.error).toBeUndefined();
    expect(store.get(selectedMetricsAtom).map(({ id }) => id)).toEqual([1]);
    expect(showWarningMessage).toHaveBeenCalledTimes(1);
    expect(showWarningMessage).toHaveBeenCalledWith(labelMetricsRemoved);
  });
});
