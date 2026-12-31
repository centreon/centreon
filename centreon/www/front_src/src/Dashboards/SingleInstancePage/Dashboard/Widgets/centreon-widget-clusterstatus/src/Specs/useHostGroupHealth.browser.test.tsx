import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptRequest, Method } from '@test-setup/api';
import { renderHook, waitFor } from '@testing-library/react';
import { HttpResponse } from 'msw';
import type { ReactElement, ReactNode } from 'react';

import { hostGroupHealthEndpoint } from '../api/endpoints';
import { useHostGroupHealth } from '../useHostGroupHealth';
import { healthResponse } from './utils';

const renderUseHostGroupHealth = (): ReturnType<
  typeof renderHook<ReturnType<typeof useHostGroupHealth>, unknown>
> => {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });
  const wrapper = ({ children }: { children: ReactNode }): ReactElement => (
    <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
  );

  return renderHook(
    () =>
      useHostGroupHealth({
        dashboardId: 1,
        globalRefreshInterval: { interval: null, type: 'manual' },
        hostGroupIds: [3, 5],
        ignoreHandledProblems: true,
        isEnabled: true,
        isOnPublicPage: false,
        // refetched every second
        panelOptions: { refreshInterval: 'custom', refreshIntervalCustom: 1 },
        refreshCount: 0,
        widgetId: 'cluster-widget',
        widgetPrefixQuery: 'cluster'
      }),
    { wrapper }
  );
};

describe('useHostGroupHealth', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('tells the time of the latest successful load, an identical refetch included', async () => {
    const answeredAt: Array<number> = [];
    interceptRequest(
      Method.GET,
      `**${hostGroupHealthEndpoint}`,
      () => {
        answeredAt.push(Date.now());

        // the same answer twice, then a failure
        return answeredAt.length <= 2
          ? HttpResponse.json(healthResponse())
          : HttpResponse.json({ code: 500, message: 'Boom' }, { status: 500 });
      },
      'getHostGroupHealth'
    );

    const { result } = renderUseHostGroupHealth();

    await waitFor(
      () => {
        expect(result.current.error).not.toBeNull();
      },
      { timeout: 5000 }
    );

    const loadedAt = result.current.lastLoadedAt?.getTime() ?? 0;
    expect(loadedAt).toBeGreaterThanOrEqual(answeredAt[1]);
    expect(loadedAt).toBeLessThan(answeredAt[2]);
    expect(result.current.hostGroups).toHaveLength(2);
    expect(result.current.error).toEqual({ message: 'Boom', statusCode: 500 });
  });
});
