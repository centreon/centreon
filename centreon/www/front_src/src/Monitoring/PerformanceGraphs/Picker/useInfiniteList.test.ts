import { act, renderHook } from '@testing-library/react-hooks';
import { JsonDecoder } from 'ts.data.json';

import useInfiniteList from './useInfiniteList';

interface Item {
  id: number;
}

const total = 60;
const pageOf = (page: number): Array<Item> =>
  Array.from({ length: Math.min(25, total - (page - 1) * 25) }, (_, index) => ({
    id: (page - 1) * 25 + index + 1
  }));

let loadNext: () => void = () => undefined;
const requested: Array<string> = [];
// like the query cache, the same request answers the same data object: a new one on every render would loop
const answers = new Map<string, unknown>();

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
    if (!queryOptions.enabled) {
      return { data: undefined, isFetching: false };
    }
    const endpoint = getEndpoint();
    requested.push(endpoint);
    const page = Number(/page=(\d+)/.exec(endpoint)?.[1]);

    if (!answers.has(endpoint)) {
      answers.set(endpoint, { meta: { total }, result: pageOf(page) });
    }

    return { data: answers.get(endpoint), isFetching: false };
  },
  useIntersectionObserver: ({ action }: { action: () => void }) => {
    loadNext = action;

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
        getEndpoint: (page) => `/items?search=${query}&page=${page}`,
        queryKey: ['items', query]
      }),
    { initialProps: { query: search } }
  );

describe('useInfiniteList', () => {
  beforeEach(() => {
    requested.length = 0;
  });

  it('loads the next page once the last item is in view, up to the total', () => {
    const { result } = render('web');

    expect(result.current.items).toHaveLength(25);
    expect(result.current.total).toBe(60);

    act(() => loadNext());
    expect(result.current.items).toHaveLength(50);

    act(() => loadNext());
    expect(result.current.items.map(({ id }) => id)).toEqual(
      Array.from({ length: 60 }, (_, index) => index + 1)
    );
  });

  it('starts over on another search', () => {
    const { result, rerender } = render('web');
    act(() => loadNext());
    expect(result.current.items).toHaveLength(50);

    rerender({ query: 'db' });

    expect(result.current.items).toHaveLength(25);
    expect(requested[requested.length - 1]).toBe('/items?search=db&page=1');
  });

  it('lists nothing while disabled', () => {
    const { result } = render('web', false);

    expect(result.current.items).toEqual([]);
    expect(requested).toEqual([]);
  });
});
