import { act, renderHook } from '@testing-library/react-hooks';
import { JsonDecoder } from 'ts.data.json';

import { pickerPageSize } from '../models';
import useInfiniteList from './useInfiniteList';

interface Item {
  id: number;
  name: string;
}

const total = 60;

const pageOf = (search: string, page: number): Array<Item> =>
  Array.from(
    { length: Math.min(pickerPageSize, total - (page - 1) * pickerPageSize) },
    (_, index) => {
      const id = (page - 1) * pickerPageSize + index + 1;

      return { id, name: `${search}-${id}` };
    }
  );

const endpointOf = (search: string, page: number): string =>
  `/items?search=${search}&page=${page}`;

// how the requests answer, by endpoint: by default, with their page
const outcomes = new Map<string, 'error' | 'pending'>();
const requested: Array<string> = [];
const refetched: Array<string> = [];
// like the query cache, the same request answers the same data object: a new one on every render would loop
const answers = new Map<string, unknown>();
// like useFetchQuery, the last data received, whatever the request, is returned while pending, failed or disabled
let lastData: unknown;

let observer = {
  action: (): void => undefined,
  loading: false,
  maxPage: 0,
  page: 0
};

// like the observer: the end of the list coming into view only loads more when allowed to
const scrollToEnd = (): void => {
  if (!observer.loading && observer.page < observer.maxPage) {
    observer.action();
  }
};

// only what the hook and the modules it imports use: the package as a whole does not load in Jest
jest.mock('@centreon/ui', () => ({
  buildListingEndpoint: () => '',
  useFetchQuery: ({
    getEndpoint,
    queryOptions
  }: {
    getEndpoint: () => string;
    queryOptions: { enabled: boolean };
  }) => {
    const base = { data: lastData, error: null, isFetching: false };
    if (!queryOptions.enabled) {
      return { ...base, isSuccess: false, refetch: () => undefined };
    }
    const endpoint = getEndpoint();
    requested.push(endpoint);
    const refetch = (): void => {
      refetched.push(endpoint);
    };
    const outcome = outcomes.get(endpoint);
    if (outcome === 'pending') {
      return { ...base, isFetching: true, isSuccess: false, refetch };
    }
    if (outcome === 'error') {
      // customFetch answers errors instead of throwing: the query succeeds, with an error
      return {
        ...base,
        error: { message: 'Internal error' },
        isSuccess: true,
        refetch
      };
    }
    if (!answers.has(endpoint)) {
      const [, search, page] = /search=(\w*)&page=(\d+)/.exec(endpoint) ?? [];
      answers.set(endpoint, {
        meta: { total },
        result: pageOf(search, Number(page))
      });
    }
    lastData = answers.get(endpoint);

    return { ...base, data: lastData, isSuccess: true, refetch };
  },
  useIntersectionObserver: (parameters: typeof observer) => {
    observer = parameters;

    return () => undefined;
  }
}));

const decoder = JsonDecoder.succeed as unknown as JsonDecoder.Decoder<never>;

const render = (search: string, enabled = true) =>
  renderHook(
    ({ query }) =>
      useInfiniteList<Item>({
        decoder,
        enabled,
        getEndpoint: (page) => endpointOf(query, page),
        queryKey: ['items', query]
      }),
    { initialProps: { query: search } }
  );

const idsOf = (items: Array<Item>): Array<number> => items.map(({ id }) => id);

describe('useInfiniteList', () => {
  beforeEach(() => {
    outcomes.clear();
    answers.clear();
    requested.length = 0;
    refetched.length = 0;
    lastData = undefined;
  });

  it('loads the next page once the end is in view, and none past the total', () => {
    const { result } = render('web');

    expect(result.current.items).toHaveLength(pickerPageSize);
    expect(result.current.total).toBe(total);

    act(() => scrollToEnd());
    act(() => scrollToEnd());
    act(() => scrollToEnd());

    expect(idsOf(result.current.items)).toEqual(
      Array.from({ length: total }, (_, index) => index + 1)
    );
    expect(requested).not.toContain(endpointOf('web', 4));
  });

  it('does not load more while a page is being loaded', () => {
    outcomes.set(endpointOf('web', 2), 'pending');
    const { result } = render('web');

    act(() => scrollToEnd());
    expect(result.current.isFetchingMore).toBe(true);
    expect(result.current.items).toHaveLength(pickerPageSize);

    act(() => scrollToEnd());
    expect(requested).not.toContain(endpointOf('web', 3));
  });

  it('shows nothing of the previous search while the new one is loading', () => {
    const { result, rerender } = render('web');
    act(() => scrollToEnd());

    outcomes.set(endpointOf('db', 1), 'pending');
    rerender({ query: 'db' });

    expect(result.current.items).toEqual([]);
    expect(result.current.isLoading).toBe(true);

    outcomes.clear();
    rerender({ query: 'db' });

    expect(result.current.items).toEqual(pageOf('db', 1));
    expect(requested).not.toContain(endpointOf('db', 2));
  });

  it('shows nothing of the previous search when the new one fails', () => {
    const { result, rerender } = render('web');

    outcomes.set(endpointOf('db', 1), 'error');
    rerender({ query: 'db' });

    expect(result.current.items).toEqual([]);
    expect(result.current.total).toBe(0);
  });

  it('asks again for a page that failed, rather than skipping it or listing a page twice', () => {
    outcomes.set(endpointOf('web', 2), 'error');
    const { result, rerender } = render('web');

    act(() => scrollToEnd());
    expect(result.current.items).toEqual(pageOf('web', 1));

    act(() => scrollToEnd());
    expect(refetched).toEqual([endpointOf('web', 2)]);
    expect(requested).not.toContain(endpointOf('web', 3));

    outcomes.clear();
    rerender({ query: 'web' });

    expect(idsOf(result.current.items)).toEqual(
      Array.from({ length: 2 * pickerPageSize }, (_, index) => index + 1)
    );
  });

  it('lists nothing while disabled', () => {
    const { result } = render('web', false);

    expect(result.current.items).toEqual([]);
    expect(requested).toEqual([]);
  });
});
