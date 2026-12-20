import { renderHook } from '@testing-library/react-hooks';

import type { HostReference } from '../deepLink';
import type { PerformanceMetric } from '../models';
import useHostGraphs from './useHostGraphs';

interface Listing {
  meta: { limit: number; page: number; total: number };
  result: Array<PerformanceMetric>;
}

/** What the request of a host and page answers: a listing, no content (204), or an error. */
type Answer = Listing | 'no content' | 'error';

/** The answers by `<host key>/<page>`; the same object each time, as the query cache gives it back. */
let answers: Record<string, Answer> = {};
/** What useFetchQuery keeps as its data: the last listing it decoded, whatever the page or host. */
let lastData: Listing | undefined;

// only what the hook and the modules it imports use: the package as a whole does not load in Jest
jest.mock('@centreon/ui', () => ({
  buildListingDecoder: () => ({}),
  buildListingEndpoint: () => '',
  useFetchQuery: ({
    getQueryKey,
    queryOptions
  }: {
    getQueryKey: () => Array<unknown>;
    queryOptions: { enabled: boolean };
  }) => {
    const idle = {
      data: lastData,
      error: null,
      isFetching: false,
      isSuccess: false,
      refetch: jest.fn()
    };
    if (!queryOptions.enabled) {
      return idle;
    }
    const [, , key, page] = getQueryKey();
    const answer = answers[`${key}/${page}`];
    if (answer === 'error') {
      return {
        ...idle,
        error: {
          additionalInformation: { code: 500, message: 'Failed' },
          message: 'Failed',
          statusCode: 500
        }
      };
    }
    if (answer !== 'no content') {
      lastData = answer;
    }

    return { ...idle, data: lastData, isSuccess: true };
  }
}));

jest.mock('react-i18next', () => ({
  useTranslation: () => ({ t: (label: string) => label })
}));

const metric = (id: number, hostId: number): PerformanceMetric => ({
  hostId,
  hostName: `host-${hostId}`,
  id,
  name: `metric-${id}`,
  performanceServiceId: hostId * 100 + (id % 3),
  serviceId: id,
  serviceName: `service-${id % 3}`,
  unit: ''
});

const listing = (
  metrics: Array<PerformanceMetric>,
  total: number
): Listing => ({ meta: { limit: 100, page: 1, total }, result: metrics });

const keyOf = (host: HostReference): string => JSON.stringify(host);

const metricIds = (
  graphs: ReturnType<typeof useHostGraphs>['graphs']
): Array<number> =>
  graphs.flatMap(({ metrics }) => metrics.map(({ id }) => id));

describe('useHostGraphs', () => {
  beforeEach(() => {
    answers = {};
    lastData = undefined;
  });

  it('waits for the first page, with nothing stored yet', () => {
    const { result } = renderHook(() => useHostGraphs({ id: 1 }));

    expect(result.current.graphs).toEqual([]);
    expect(result.current.isLoading).toBe(true);
  });

  it('does not store the page before as the next one when the next one has no content', () => {
    const host = { id: 1 };
    const first = [1, 2, 3].map((id) => metric(id, 1));
    // two pages announced, the second answering 204: useFetchQuery gives back the first one again
    answers[`${keyOf(host)}/1`] = listing(first, 6);
    answers[`${keyOf(host)}/2`] = 'no content';

    const { result } = renderHook(() => useHostGraphs(host));

    expect(result.current.graphs).toEqual([]);
    expect(result.current.isLoading).toBe(true);
  });

  it('stores the same page again when coming back to a host, after another one failed', () => {
    const first = { id: 1 };
    const second = { id: 2 };
    const metrics = [1, 2].map((id) => metric(id, 1));
    answers[`${keyOf(first)}/1`] = listing(metrics, metrics.length);
    answers[`${keyOf(second)}/1`] = 'error';

    const { rerender, result } = renderHook(({ host }) => useHostGraphs(host), {
      initialProps: { host: first }
    });
    expect(metricIds(result.current.graphs)).toEqual([1, 2]);

    rerender({ host: second });
    expect(result.current.graphs).toEqual([]);
    expect(result.current.error).toBe('Failed');

    // the listing of the first host comes back from the cache, as the same object
    rerender({ host: first });
    expect(metricIds(result.current.graphs)).toEqual([1, 2]);
    expect(result.current.isLoading).toBe(false);
  });
});
