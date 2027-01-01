import { SnackbarProvider } from '@centreon/ui';

import { rs } from '@rstest/core';
import {
  onlineManager,
  QueryClient,
  QueryClientProvider
} from '@tanstack/react-query';
import {
  getRequestCalls,
  interceptAPIRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { render } from '@test-setup/render';
import { act, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createStore, Provider } from 'jotai';
import type { ReactElement } from 'react';

import { getDashboardEndpoint } from '../../../api/endpoints';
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

const Page = ({ hasGrid = true }: { hasGrid?: boolean }): ReactElement => {
  const { saveDashboard } = useSaveDashboard();

  return (
    <div className={hasGrid ? 'react-grid-layout' : undefined}>
      <button onClick={saveDashboard} type="button">
        Save
      </button>
    </div>
  );
};

const updateDashboard = 'updateDashboard';

describe('Save of a dashboard', () => {
  beforeEach(() => {
    expect.hasAssertions();
    rs.spyOn(routerParams, 'useParams').mockReturnValue({ dashboardId: '1' });
    interceptAPIRequest({
      alias: updateDashboard,
      method: Method.POST,
      path: getDashboardEndpoint('1'),
      statusCode: 204
    });
  });

  afterEach(() => {
    onlineManager.setOnline(true);
  });

  it('is in progress from the click to the answer, and sends what the dashboard was at the click', async () => {
    const queryClient = new QueryClient();
    const store = createStore();
    store.set(dashboardAtom, { layout: [panel] } as never);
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
    expect(getRequestCalls(updateDashboard)).toHaveLength(0);

    onlineManager.setOnline(true);
    await waitFor(() => expect(queryClient.isMutating()).toEqual(0));

    const saves = getRequestCalls(updateDashboard);
    expect(saves).toHaveLength(1);
    expect(saves[0].request.body).toContain(panel.name);
  });

  it('is sent without a thumbnail when it cannot be drawn', async () => {
    const queryClient = new QueryClient();
    const store = createStore();
    store.set(dashboardAtom, { layout: [panel] } as never);
    render(
      <QueryClientProvider client={queryClient}>
        <Provider store={store}>
          <SnackbarProvider>
            <Page hasGrid={false} />
          </SnackbarProvider>
        </Provider>
      </QueryClientProvider>
    );

    await userEvent.click(screen.getByRole('button', { name: 'Save' }));

    const { request } = await waitForRequest(updateDashboard);
    expect(request.body).toContain(panel.name);
    expect(request.body).not.toContain('thumbnail');
  });

  it('is in progress as soon as it is asked', () => {
    const queryClient = new QueryClient();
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
