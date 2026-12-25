import { federatedWidgetsAtom, userAtom } from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { HttpResponse } from 'msw';
import { type ReactElement, Suspense } from 'react';
import { initReactI18next } from 'react-i18next';
import { MemoryRouter, Route, Routes } from 'react-router';

import { dashboardAtom } from './atoms';
import { DashboardEditActions } from './components/DashboardEdit/DashboardEditActions';
import useDashboardDetails from './hooks/useDashboardDetails';
import Layout from './Layout';
import { internalWidgetComponents } from './Widgets/widgets';

const author = { id: 1, name: 'admin' };

const savedDashboard = {
  created_at: '2026-12-25T00:00:00Z',
  created_by: author,
  description: null,
  id: 1,
  is_favorite: false,
  name: 'My dashboard',
  own_role: 'editor',
  panels: [
    {
      id: 1,
      layout: { height: 4, min_height: 2, min_width: 2, width: 6, x: 0, y: 0 },
      name: 'centreon-widget-clock',
      widget_settings: {
        data: [],
        options: {
          displayType: 'clock',
          showDate: true,
          showTimezone: true,
          timeFormat: '24'
        }
      },
      widget_type: '/widgets/clock'
    }
  ],
  refresh: { interval: null, type: 'manual' },
  shares: { contact_groups: [], contacts: [] },
  thumbnail: null,
  updated_at: '2026-12-25T00:00:00Z',
  updated_by: author
};

const Page = (): ReactElement => {
  const { panels } = useDashboardDetails({
    dashboardId: '1',
    isOnPublicPage: false
  });

  return (
    <>
      <DashboardEditActions panels={panels} />
      <Layout />
    </>
  );
};

const initialize = (search: string): ReturnType<typeof createStore> => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  interceptRequest(
    Method.GET,
    '**/configuration/dashboards/1',
    () => HttpResponse.json(savedDashboard),
    'getDashboard'
  );

  const store = createStore();
  store.set(federatedWidgetsAtom, internalWidgetComponents);
  store.set(userAtom, {
    alias: 'admin',
    dashboard: {
      createDashboards: true,
      manageAllDashboards: true,
      viewDashboards: true
    },
    locale: 'en',
    name: 'admin',
    timezone: 'UTC'
  } as never);

  render(
    <QueryClientProvider
      client={
        new QueryClient({ defaultOptions: { queries: { retry: false } } })
      }
    >
      <Provider store={store}>
        <MemoryRouter initialEntries={[`/dashboards/1${search}`]}>
          <Suspense fallback="Loading the page">
            <Routes>
              <Route element={<Page />} path="/dashboards/:dashboardId" />
            </Routes>
          </Suspense>
        </MemoryRouter>
      </Provider>
    </QueryClientProvider>
  );

  return store;
};

describe('Dashboard opened in edit mode', () => {
  it('displays the saved widgets, which can be moved, without updating endlessly', async () => {
    const store = initialize('?edit=true');

    await screen.findByText('UTC');
    expect(screen.getByTestId('save_dashboard')).toBeDisabled();
    expect(store.get(dashboardAtom).layout).toMatchObject([
      { h: 4, i: '1', static: false, w: 6, x: 0, y: 0 }
    ]);

    let updates = 0;
    store.sub(dashboardAtom, () => {
      updates += 1;
    });
    await new Promise((resolve) => {
      setTimeout(resolve, 300);
    });

    expect(updates).toBe(0);
  });

  it('keeps the widgets fixed when it is opened to be viewed', async () => {
    const store = initialize('');

    await screen.findByText('UTC');
    await waitFor(() =>
      expect(store.get(dashboardAtom).layout).toMatchObject([{ static: true }])
    );
    expect(screen.getByTestId('edit_dashboard')).toBeInTheDocument();
  });
});
