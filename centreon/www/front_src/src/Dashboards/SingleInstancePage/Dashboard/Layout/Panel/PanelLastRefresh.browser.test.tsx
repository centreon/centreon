import { userAtom } from '@centreon/ui-context';

import { rs } from '@rstest/core';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render } from '@test-setup/render';
import { act, fireEvent, screen } from '@testing-library/react';
import { createStore, Provider } from 'jotai';

import { subscribeToClock } from '../../hooks/sharedClock';
import PanelLastRefresh from './PanelLastRefresh';

const path = '/widgets/graph';

interface InitializeProps {
  ids?: Array<string>;
  locale?: string;
  setRefreshCount?: (id: string) => void;
  withData?: boolean;
}

const initialize = ({
  ids = ['a'],
  locale = 'en',
  setRefreshCount,
  withData = true
}: InitializeProps): QueryClient => {
  // No garbage collection: its timers would add up to the clock's.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: Number.POSITIVE_INFINITY } }
  });
  const store = createStore();

  store.set(userAtom, { locale, timezone: 'Europe/Paris' } as never);
  if (withData) {
    ids.forEach((id) => {
      queryClient.setQueryData([`${path}_${id}`, 'metrics'], {});
    });
  }

  render(
    <QueryClientProvider client={queryClient}>
      <Provider store={store}>
        {ids.map((id) => (
          <PanelLastRefresh
            id={id}
            key={id}
            path={path}
            setRefreshCount={setRefreshCount}
          />
        ))}
      </Provider>
    </QueryClientProvider>
  );

  return queryClient;
};

// Starts a fetch of the widget data, and returns how to end it.
const fetchWidgetData = (queryClient: QueryClient): (() => void) => {
  let resolve: (data: object) => void = () => undefined;

  act(() => {
    queryClient
      .fetchQuery({
        queryFn: () =>
          new Promise<object>((resolveFetch) => {
            resolve = resolveFetch;
          }),
        queryKey: [`${path}_a`, 'metrics'],
        staleTime: 0
      })
      .catch(() => undefined);
  });

  return () => resolve({});
};

// Lets the query notifications, scheduled on timers, through.
const flushQueries = async (): Promise<void> => {
  for (const _ of [1, 2, 3]) {
    await act(async () => {
      await Promise.resolve();
      rs.advanceTimersByTime(1);
    });
  }
};

const advanceTime = (milliseconds: number): void => {
  act(() => {
    rs.advanceTimersByTime(milliseconds);
  });
};

describe('Widget last refresh indicator', () => {
  beforeEach(() => {
    expect.hasAssertions();
    rs.useFakeTimers();
  });

  afterEach(() => {
    rs.useRealTimers();
  });

  it('displays the time since the last refresh, in seconds then in minutes', () => {
    initialize({});

    expect(screen.getByText('0s')).toBeVisible();

    advanceTime(15_000);

    expect(screen.getByText('15s')).toBeVisible();

    advanceTime(105_000);

    expect(screen.getByText('2m')).toBeVisible();
  });

  it('uses the short units of the user locale', () => {
    initialize({ locale: 'fr_FR' });

    advanceTime(2 * 24 * 60 * 60 * 1_000);

    expect(screen.getByText('2j')).toBeVisible();
  });

  it('displays nothing while the widget has no data', () => {
    initialize({ withData: false });

    expect(screen.queryByText('0s')).not.toBeInTheDocument();
  });

  it('refreshes the widget when the indicator is clicked', () => {
    const setRefreshCount = rs.fn();
    initialize({ setRefreshCount });

    fireEvent.click(screen.getByRole('button', { name: 'Refresh' }));

    expect(setRefreshCount).toHaveBeenCalledWith('a');
  });

  it('is a button reachable with the keyboard', () => {
    initialize({ setRefreshCount: rs.fn() });

    const button = screen.getByRole('button', { name: 'Refresh' });
    button.focus();

    expect(button.tagName).toBe('BUTTON');
    expect(document.activeElement).toBe(button);
    expect(button).toHaveTextContent('0s');
  });

  it('is plain text when the widget cannot be refreshed', () => {
    initialize({});

    expect(screen.getByText('0s')).toBeVisible();
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });

  it('is plain text while the widget data is fetched', async () => {
    const queryClient = initialize({ setRefreshCount: rs.fn() });

    expect(screen.getByRole('button', { name: 'Refresh' })).toBeVisible();

    fetchWidgetData(queryClient);
    await flushQueries();

    expect(screen.getByText('0s')).toBeVisible();
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });

  it('starts again from 0s when the widget data is fetched again', async () => {
    const queryClient = initialize({});

    advanceTime(15_000);

    expect(screen.getByText('15s')).toBeVisible();

    const endFetch = fetchWidgetData(queryClient);
    await flushQueries();

    expect(screen.getByText('0s')).toBeVisible();

    endFetch();
    await flushQueries();
    advanceTime(3_000);

    expect(screen.getByText('2s')).toBeVisible();
  });

  it('runs a single clock for every indicator', () => {
    initialize({ ids: ['a', 'b', 'c'] });

    expect(screen.getAllByText('0s')).toHaveLength(3);
    expect(rs.getTimerCount()).toBe(1);

    advanceTime(15_000);

    expect(screen.getAllByText('15s')).toHaveLength(3);
  });
});

describe('Shared clock', () => {
  beforeEach(() => {
    expect.hasAssertions();
    rs.useFakeTimers();
  });

  afterEach(() => {
    rs.useRealTimers();
  });

  it('ticks every second only while something listens to it', () => {
    const firstListener = rs.fn();
    const secondListener = rs.fn();

    const unsubscribeFirst = subscribeToClock(firstListener);
    const unsubscribeSecond = subscribeToClock(secondListener);

    expect(rs.getTimerCount()).toBe(1);

    rs.advanceTimersByTime(1_000);

    expect(firstListener).toHaveBeenCalledTimes(1);
    expect(secondListener).toHaveBeenCalledTimes(1);

    unsubscribeFirst();
    rs.advanceTimersByTime(1_000);

    expect(firstListener).toHaveBeenCalledTimes(1);
    expect(secondListener).toHaveBeenCalledTimes(2);

    unsubscribeSecond();

    expect(rs.getTimerCount()).toBe(0);
  });
});
