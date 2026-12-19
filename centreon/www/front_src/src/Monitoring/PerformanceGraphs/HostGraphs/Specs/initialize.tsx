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
  dataEndpoint,
  metricsEndpoint,
  statusHistoryEndpoint
} from '../../api/endpoints';
import HostGraphsPage from '..';
import {
  listedServices,
  toMetricMembers,
  toPerformanceData,
  toStatusHistory
} from './utils';

type Services = typeof listedServices;

interface Props {
  /** The query string of the link the page is opened with. */
  search: string;
  /** The services the API lists for the host; none for a host the user may not see. */
  services?: Services;
  /** How many times the metrics listing fails, with a 500, before answering. */
  metricsFailures?: number;
}

export const metricsFailureMessage = 'The metric catalog could not be read';

const pageSize = 100;

/** Where the tests run: the page moves the URL, it is put back after each test. */
const runnerPath = window.location.pathname;

export const restoreLocation = (): void => {
  window.history.replaceState({}, '', runnerPath);
};

const initialize = ({
  search,
  services = listedServices,
  metricsFailures = 0
}: Props): RenderResult & { store: ReturnType<typeof createStore> } => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });
  window.history.replaceState({}, '', `${runnerPath}${search}`);

  const store = createStore();
  store.set(userAtom, {
    alias: 'admin',
    locale: 'en',
    name: 'admin',
    timezone: 'UTC'
  } as unknown as User);

  let failuresLeft = metricsFailures;
  interceptRequest(
    Method.GET,
    `**${metricsEndpoint}?**`,
    ({ request }) => {
      if (failuresLeft > 0) {
        failuresLeft -= 1;

        return HttpResponse.json(
          { code: 500, message: metricsFailureMessage },
          { status: 500 }
        );
      }
      const page = Number(request.url.searchParams.get('page'));
      const members = toMetricMembers(services);

      return HttpResponse.json({
        member: members.slice((page - 1) * pageSize, page * pageSize),
        totalItems: members.length
      });
    },
    'getHostMetrics'
  );

  interceptRequest(
    Method.GET,
    `**${dataEndpoint}?**`,
    ({ request }) =>
      HttpResponse.json(
        toPerformanceData({
          end: request.url.searchParams.get('end') ?? '',
          metricIds: request.url.searchParams.getAll('metric_id[]').map(Number),
          services,
          start: request.url.searchParams.get('start') ?? ''
        })
      ),
    'getData'
  );

  interceptRequest(
    Method.GET,
    `**${statusHistoryEndpoint}?**`,
    ({ request }) =>
      HttpResponse.json(
        toStatusHistory({
          end: request.url.searchParams.get('end') ?? '',
          serviceIds: request.url.searchParams
            .getAll('performance_service_id[]')
            .map(Number),
          services,
          start: request.url.searchParams.get('start') ?? ''
        })
      ),
    'getStatusHistory'
  );

  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  return {
    ...render(
      <Provider store={store}>
        <QueryClientProvider client={queryClient}>
          <SnackbarProvider>
            <BrowserRouter>
              <div className="h-screen">
                <HostGraphsPage />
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
