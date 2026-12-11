import { renderHook } from '@testing-library/react-hooks';
import { createStore, Provider } from 'jotai';
import { createElement, type ReactNode } from 'react';

import { selectedMetricsAtom } from './atoms';
import type { PerformanceMetric } from './models';
import {
  labelLinkNothingFound,
  labelLinkPartlyFound,
  labelLinkTooManyMetrics
} from './translatedLabels';
import useDeepLink from './useDeepLink';

const showWarningMessage = jest.fn();
let answer: (page: number) => {
  data?: { meta: { total: number }; result: Array<PerformanceMetric> };
  error?: { message: string };
};
const requestedPages: Array<number> = [];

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
  }) => {
    if (!queryOptions.enabled) {
      return { data: undefined, error: null };
    }
    const page = Number(/[?&]page=(\d+)/.exec(getEndpoint())?.[1]);
    requestedPages.push(page);

    return { error: null, ...answer(page) };
  },
  useSnackbar: () => ({ showWarningMessage })
}));

jest.mock('react-i18next', () => ({
  useTranslation: () => ({ t: (label: string) => label })
}));

const metric = (id: number, hostName = 'web-01'): PerformanceMetric => ({
  hostId: 1,
  hostName,
  id,
  name: `metric-${id}`,
  performanceServiceId: 1,
  serviceId: 1,
  serviceName: 'Ping',
  unit: 'ms'
});

const previous = [metric(99, 'previous')];

const render = (
  resources: Array<{ hostName: string; serviceName?: string }>
) => {
  const store = createStore();
  store.set(selectedMetricsAtom, previous);
  const wrapper = ({ children }: { children: ReactNode }) =>
    createElement(Provider, { store }, children);

  renderHook(() => useDeepLink({ period: null, resources }), { wrapper });

  return store;
};

describe('useDeepLink', () => {
  beforeEach(() => {
    showWarningMessage.mockClear();
    requestedPages.length = 0;
  });

  it('draws the metrics found, in place of the selection, and names what was not found', () => {
    answer = () => ({
      data: { meta: { total: 2 }, result: [metric(1), metric(2)] }
    });

    const store = render([
      { hostName: 'web-01', serviceName: 'Ping' },
      { hostName: 'db-01' }
    ]);

    expect(store.get(selectedMetricsAtom).map(({ id }) => id)).toEqual([1, 2]);
    expect(showWarningMessage).toHaveBeenCalledWith(labelLinkPartlyFound);
    expect(requestedPages).toContain(1);
    expect(requestedPages).not.toContain(2);
  });

  it('leaves the selection as it was when nothing is found', () => {
    answer = () => ({ data: { meta: { total: 0 }, result: [] } });

    const store = render([{ hostName: 'unknown' }]);

    expect(store.get(selectedMetricsAtom)).toEqual(previous);
    expect(showWarningMessage).toHaveBeenCalledWith(labelLinkNothingFound);
  });

  it('leaves the selection as it was when the lookup fails', () => {
    answer = () => ({ error: { message: 'Bad request' } });

    const store = render([{ hostName: 'web-01' }]);

    expect(store.get(selectedMetricsAtom)).toEqual(previous);
    expect(showWarningMessage).not.toHaveBeenCalled();
  });

  it('asks for the pages needed, up to 300 metrics, and says when it cuts', () => {
    answer = (page) => ({
      data: {
        meta: { total: 450 },
        result: Array.from({ length: 100 }, (_, index) =>
          metric((page - 1) * 100 + index + 1)
        )
      }
    });

    const store = render([{ hostName: 'web-01' }]);

    expect(new Set(requestedPages)).toEqual(new Set([1, 2, 3]));
    expect(store.get(selectedMetricsAtom)).toHaveLength(300);
    expect(showWarningMessage).toHaveBeenCalledWith(labelLinkTooManyMetrics);
  });

  it('asks for nothing without a resource', () => {
    answer = () => ({ data: { meta: { total: 0 }, result: [] } });

    const store = render([]);

    expect(requestedPages).toEqual([]);
    expect(store.get(selectedMetricsAtom)).toEqual(previous);
  });
});
