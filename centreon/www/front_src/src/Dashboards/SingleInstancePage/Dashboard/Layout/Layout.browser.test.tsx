import { TestQueryProvider } from '@centreon/ui';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import { createStore, Provider } from 'jotai';
import { MemoryRouter } from 'react-router';

import { dashboardAtom } from '../atoms';
import type { Panel } from '../models';
import PanelsLayout from './Layout';

const panels = [
  {
    data: {},
    h: 3,
    i: '1',
    name: 'centreon-widget-text',
    options: { name: 'Widget' },
    panelConfiguration: { path: '/widgets/text' },
    w: 6,
    x: 0,
    y: 0
  }
] as unknown as Array<Panel>;

describe('Dashboard panels on a public page', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('displays no widget actions box when there is no action', async () => {
    const store = createStore();
    store.set(dashboardAtom, { layout: panels });

    render(
      <TestQueryProvider>
        <Provider store={store}>
          <MemoryRouter>
            <PanelsLayout
              canEdit={false}
              dashboardId={1}
              displayMoreActions={false}
              isStatic
              panels={panels}
            />
          </MemoryRouter>
        </Provider>
      </TestQueryProvider>
    );

    expect(await screen.findByText('Widget')).toBeInTheDocument();
    expect(
      document.querySelector('.cf-widget-overlay-actions')
    ).not.toBeInTheDocument();
  });

  it('displays no time since the last refresh', async () => {
    const store = createStore();
    store.set(dashboardAtom, { layout: panels });
    const queryClient = new QueryClient();
    // Data of the widget, as once fetched.
    queryClient.setQueryData(['/widgets/text_1', 'data'], {});

    render(
      <QueryClientProvider client={queryClient}>
        <Provider store={store}>
          <MemoryRouter>
            <PanelsLayout
              canEdit={false}
              dashboardId={1}
              displayMoreActions={false}
              isStatic
              panels={panels}
            />
          </MemoryRouter>
        </Provider>
      </QueryClientProvider>
    );

    expect(await screen.findByText('Widget')).toBeInTheDocument();
    expect(
      document.querySelector('.cf-widget-overlay-info')
    ).not.toBeInTheDocument();
    expect(screen.queryByText('0s')).not.toBeInTheDocument();
  });
});

describe('Dashboard panels on a dashboard page', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('displays the time since the last refresh of the widget data', async () => {
    const store = createStore();
    store.set(dashboardAtom, { layout: panels });
    const queryClient = new QueryClient();
    // Data of the widget, as once fetched.
    queryClient.setQueryData(['/widgets/text_1', 'data'], {});

    render(
      <QueryClientProvider client={queryClient}>
        <Provider store={store}>
          <MemoryRouter>
            <PanelsLayout
              canEdit={false}
              dashboardId={1}
              isStatic
              panels={panels}
            />
          </MemoryRouter>
        </Provider>
      </QueryClientProvider>
    );

    expect(await screen.findByText('Widget')).toBeInTheDocument();
    await waitFor(() =>
      expect(
        document.querySelector('.cf-widget-overlay-info')
      ).toHaveTextContent('0s')
    );
  });
});
