import { SnackbarProvider } from '@centreon/ui';

import { rs } from '@rstest/core';
import {
  onlineManager,
  QueryClient,
  QueryClientProvider
} from '@tanstack/react-query';
import { render } from '@test-setup/render';
import { act, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createStore, Provider } from 'jotai';
import type { ReactElement } from 'react';

import { dashboardAtom } from '../atoms';
import { routerParams } from './useDashboardDetails';
import useSaveDashboard from './useSaveDashboard';

const panel = {
  h: 4,
  i: '1',
  name: 'Panel of the dashboard',
  panelConfiguration: { path: '/widgets/text' },
  w: 4,
  x: 0,
  y: 0
};

const Page = (): ReactElement => {
  const { saveDashboard } = useSaveDashboard();

  return (
    <div className="react-grid-layout">
      <button onClick={saveDashboard} type="button">
        Save
      </button>
    </div>
  );
};

const getSaves = (): Array<string> =>
  rs
    .mocked(window.fetch)
    .mock.calls.filter(([, options]) => options?.method === 'POST')
    .map(([, options]) =>
      JSON.stringify(Array.from((options?.body as FormData).entries()))
    );

describe('Save of a dashboard', () => {
  afterEach(() => {
    onlineManager.setOnline(true);
  });

  it('is in progress from the click to the answer, and sends what the dashboard was at the click', async () => {
    const queryClient = new QueryClient();
    const store = createStore();
    store.set(dashboardAtom, { layout: [panel] } as never);
    rs.spyOn(routerParams, 'useParams').mockReturnValue({ dashboardId: '1' });
    rs.spyOn(window, 'fetch').mockImplementation(
      async () => new Response(null, { status: 204 })
    );
    render(
      <QueryClientProvider client={queryClient}>
        <Provider store={store}>
          <SnackbarProvider>
            <Page />
          </SnackbarProvider>
        </Provider>
      </QueryClientProvider>
    );
    onlineManager.setOnline(false);

    await userEvent.click(screen.getByRole('button', { name: 'Save' }));
    expect(queryClient.isMutating()).toBeGreaterThan(0);

    act(() => store.set(dashboardAtom, { layout: [] }));
    // The thumbnail is ready: the request waits for the network.
    await waitFor(() => expect(queryClient.isMutating()).toEqual(2));
    expect(getSaves()).toHaveLength(0);

    onlineManager.setOnline(true);
    await waitFor(() => expect(queryClient.isMutating()).toEqual(0));

    expect(getSaves()).toEqual([expect.stringContaining(panel.name)]);
  });

  it('is in progress as soon as it is asked', () => {
    const queryClient = new QueryClient();
    rs.spyOn(routerParams, 'useParams').mockReturnValue({ dashboardId: '1' });
    rs.spyOn(window, 'fetch').mockImplementation(
      async () => new Response(null, { status: 204 })
    );
    render(
      <QueryClientProvider client={queryClient}>
        <Provider store={createStore()}>
          <SnackbarProvider>
            <Page />
          </SnackbarProvider>
        </Provider>
      </QueryClientProvider>
    );

    screen.getByRole('button', { name: 'Save' }).click();

    expect(queryClient.isMutating()).toEqual(1);
  });
});
