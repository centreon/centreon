import { SnackbarProvider } from '@centreon/ui';
import { refreshIntervalAtom, userAtom } from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptAPIRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import type { RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter } from 'react-router';

import navigationAtom from '../../../../Navigation/navigationAtoms';
import routeMap from '../../../../reactRoutes/routeMap';
import BrokerStatistics from '..';
import {
  brokerStatisticsPollersEndpoint,
  getBrokerStatisticsEndpoint
} from '../api/endpoints';
import {
  centralId,
  centralStatistics,
  pollerId,
  pollerStatistics
} from './statistics';

const allPollers = [
  { id: pollerId, is_local: false, name: 'Paris' },
  { id: centralId, is_local: true, name: 'Central' }
];

const everyPage = [
  routeMap.brokerStatistics,
  routeMap.engineStatistics,
  routeMap.pollerPerformance,
  routeMap.resources,
  '60901'
];

interface Props {
  // what the menu gives access to: every page unless told
  allowedPages?: Array<string>;
  central?: object;
  centralStatus?: 200 | 404 | 500;
  // how long the poller that is not this server takes to answer
  pollerDelay?: number;
  pollers?: Array<object>;
  pollersStatus?: 200 | 500;
  // the query of the URL the page opens at
  query?: string;
  refreshInterval?: number;
}

export const interceptCentral = (
  statistics: object,
  statusCode: 200 | 404 | 500 = 200
): void => {
  interceptAPIRequest({
    alias: 'getCentral',
    method: Method.GET,
    path: `**/api${getBrokerStatisticsEndpoint(centralId)}`,
    response:
      statusCode === 200 ? statistics : { code: statusCode, message: 'Failed' },
    statusCode
  });
};

export const interceptPollers = (
  statusCode: 200 | 500 = 200,
  member: Array<object> = allPollers
): void => {
  interceptAPIRequest({
    alias: 'getPollers',
    method: Method.GET,
    path: `**/api${brokerStatisticsPollersEndpoint}`,
    response:
      statusCode === 200
        ? { member, totalItems: member.length }
        : { code: statusCode, message: 'Failed' },
    statusCode
  });
};

const initialize = ({
  allowedPages = everyPage,
  central = centralStatistics,
  centralStatus,
  pollerDelay = 0,
  pollers,
  pollersStatus,
  query = '',
  refreshInterval = 3600
}: Props = {}): RenderResult => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  const store = createStore();
  store.set(navigationAtom, {
    result: allowedPages.map((page) =>
      page.startsWith('/')
        ? { is_react: true, label: page, url: page }
        : { label: page, page }
    ),
    status: true
  });
  store.set(refreshIntervalAtom, refreshInterval);
  store.set(userAtom, {
    ...store.get(userAtom),
    locale: 'en_US',
    timezone: 'Europe/Paris'
  });

  interceptPollers(pollersStatus, pollers);
  interceptCentral(central, centralStatus);
  interceptAPIRequest({
    alias: 'getPoller',
    delay: pollerDelay,
    method: Method.GET,
    path: `**/api${getBrokerStatisticsEndpoint(pollerId)}`,
    response: pollerStatistics
  });

  // A client of its own, so no cache leaks from one test to the next.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  window.history.replaceState(null, '', `${routeMap.brokerStatistics}${query}`);

  return render(
    <BrowserRouter>
      <SnackbarProvider>
        <QueryClientProvider client={queryClient}>
          <Provider store={store}>
            <div className="h-screen">
              <BrokerStatistics />
            </div>
          </Provider>
        </QueryClientProvider>
      </SnackbarProvider>
    </BrowserRouter>
  );
};

export default initialize;
