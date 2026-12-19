import { renderHook } from '@testing-library/react-hooks';
import { createStore, Provider } from 'jotai';
import { createElement, type ReactNode } from 'react';

import { selectedMetricsAtom } from '../atoms';
import { withSeriesStyle } from '../Display/display';
import { defaultDisplay } from '../Display/models';
import type { PerformanceData, PerformanceMetric } from '../models';
import {
  labelMetricsRemoved,
  labelUnreadableAnswer
} from '../translatedLabels';
import useDisplayedChartData from './useDisplayedChartData';

const showWarningMessage = jest.fn();
let answer: (endpoint: string) => {
  data?: PerformanceData;
  error?: {
    additionalInformation?: unknown;
    message: string;
    statusCode: number;
  } | null;
  isFetching?: boolean;
};

/** An error as useFetchQuery gives it when the API answered it, as JSON with a message. */
const apiError = (
  statusCode: number,
  message: string
): { additionalInformation: unknown; message: string; statusCode: number } => ({
  additionalInformation: { code: statusCode, message },
  message,
  statusCode
});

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
  display = defaultDisplay,
  props: Pick<
    Parameters<typeof useDisplayedChartData>[0],
    'onMissingMetrics' | 'reportsMissingMetrics'
  > = {}
): {
  result: { current: ReturnType<typeof useDisplayedChartData> };
  store: ReturnType<typeof createStore>;
} => {
  const store = createStore();
  store.set(selectedMetricsAtom, [selected(1), selected(2)]);
  const wrapper = ({ children }: { children: ReactNode }) =>
    createElement(Provider, { store }, children);

  const { result } = renderHook(
    () =>
      useDisplayedChartData({
        display,
        end: '2026-12-11T00:00:00.000Z',
        metricIds: [1, 2],
        start: '2026-12-10T00:00:00.000Z',
        ...props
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
      error: apiError(503, 'The stored performance data could not be read.')
    });

    const { result } = render();

    expect(result.current.error).toBe(
      'The stored performance data could not be read.'
    );
    expect(result.current.isLoading).toBe(false);
    expect(result.current.chartData).toBeUndefined();
  });

  it('shows a message of its own for an answer that is not an error of the API', () => {
    // a 200 whose HTML body could not be decoded: the message of the decoder holds the body
    answer = () => ({
      error: {
        message: 'PerformanceData decoder failed: "<html>Sign in</html>"',
        statusCode: 200
      }
    });

    const { result } = render();

    expect(result.current.error).toBe(labelUnreadableAnswer);
    expect(result.current.isLoading).toBe(false);
  });

  it('spins, with no error shown, while the request is asked again', () => {
    answer = () => ({
      error: apiError(502, 'Bad gateway'),
      isFetching: true
    });

    const { result } = render();

    expect(result.current.error).toBeUndefined();
    expect(result.current.isLoading).toBe(true);
  });

  it('drops the metrics no longer available and tells it once, lines and bars alike', () => {
    answer = () => ({
      error: apiError(422, '[metric_id] Metrics not found: 2.\n')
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

  it('hands the missing metrics of lines and bars, merged, to a chart that is not the selection, and leaves the selection alone', () => {
    // each request is refused for the metrics it asked for
    answer = (endpoint) => ({
      error: apiError(
        422,
        `[metric_id] Metrics not found: ${[
          ...decodeURIComponent(endpoint).matchAll(/metric_id\[\]=(\d+)/g)
        ]
          .map(([, id]) => id)
          .join(', ')}.\n`
      )
    });
    const onMissingMetrics = jest.fn();

    // metric 2 as bars: lines ask for 1, bars for 2
    const { result, store } = render(
      withSeriesStyle(defaultDisplay, 2, { type: 'bar' }),
      { onMissingMetrics, reportsMissingMetrics: false }
    );

    expect(result.current.error).toBeUndefined();
    expect(onMissingMetrics).toHaveBeenCalledTimes(1);
    expect(onMissingMetrics).toHaveBeenCalledWith([1, 2]);
    expect(store.get(selectedMetricsAtom).map(({ id }) => id)).toEqual([1, 2]);
    expect(showWarningMessage).not.toHaveBeenCalled();
  });
});
