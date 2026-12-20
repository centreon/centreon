import { Method, SnackbarProvider } from '@centreon/ui';
import { type User, userAtom } from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptRequest } from '@test-setup/api';
import { render } from '@test-setup/render';
import type { RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { HttpResponse } from 'msw';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter } from 'react-router';

import {
  hostsEndpoint,
  metricsEndpoint,
  savedGraphsEndpoint,
  servicesEndpoint
} from '../api/endpoints';
import { performanceGraphsPath } from '../deepLink';
import PerformanceGraphsPage from '../Page';
import {
  hostId,
  hostName,
  interceptSeriesAndStatus,
  listedServices,
  toMetricMembers
} from './utils';

interface Props {
  /** How many snackbars may show at once: raised so that a test can tell one warning from several. */
  maxSnackbars?: number;
  missingMetricIds?: Array<number>;
  /** The query string of the link the page is opened with. */
  search?: string;
  timezone?: string;
}

/** Where the tests run: the page moves the URL, it is put back after each test. */
const runnerPath = window.location.pathname;

export const restoreLocation = (): void => {
  window.history.replaceState({}, '', runnerPath);
};

const listing = (
  member: Array<Record<string, unknown>>
): Record<string, unknown> => ({ member, totalItems: member.length });

const initialize = ({
  maxSnackbars,
  missingMetricIds,
  search = '',
  timezone = 'UTC'
}: Props = {}): RenderResult & { store: ReturnType<typeof createStore> } => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });
  window.history.replaceState({}, '', `${performanceGraphsPath}${search}`);

  const store = createStore();
  store.set(userAtom, {
    alias: 'admin',
    locale: 'en',
    name: 'admin',
    timezone
  } as unknown as User);

  interceptRequest(
    Method.GET,
    `**${hostsEndpoint}?**`,
    () => HttpResponse.json(listing([{ id: hostId, name: hostName }])),
    'getHosts'
  );
  interceptRequest(
    Method.GET,
    `**${servicesEndpoint}?**`,
    () =>
      HttpResponse.json(
        listing(
          listedServices.map(({ name, performanceServiceId }) => ({
            host_id: hostId,
            host_name: hostName,
            id: performanceServiceId,
            name,
            service_id: performanceServiceId + 1000
          }))
        )
      ),
    'getServices'
  );
  // the picker asks for the metrics of the services ticked, a link for those of the resources it names
  interceptRequest(
    Method.GET,
    `**${metricsEndpoint}?**`,
    ({ request }) => {
      const serviceIds = request.url.searchParams
        .getAll('performance_service_id[in][]')
        .map(Number);
      const resources = request.url.searchParams.getAll('resource[in][]');
      const services = listedServices.filter(
        ({ name, performanceServiceId }) =>
          serviceIds.includes(performanceServiceId) ||
          resources.some(
            (resource) =>
              resource === hostName || resource === `${hostName};${name}`
          )
      );

      return HttpResponse.json(listing(toMetricMembers(services)));
    },
    'getMetrics'
  );
  interceptRequest(
    Method.GET,
    `**${savedGraphsEndpoint}`,
    () => HttpResponse.json({ member: [] }),
    'getSavedGraphs'
  );
  interceptSeriesAndStatus({ missingMetricIds, services: listedServices });

  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  return {
    ...render(
      <Provider store={store}>
        <QueryClientProvider client={queryClient}>
          <SnackbarProvider maxSnackbars={maxSnackbars}>
            <BrowserRouter>
              <div className="h-screen">
                <PerformanceGraphsPage />
              </div>
            </BrowserRouter>
          </SnackbarProvider>
        </QueryClientProvider>
      </Provider>
    ),
    store
  };
};

export default initialize;
