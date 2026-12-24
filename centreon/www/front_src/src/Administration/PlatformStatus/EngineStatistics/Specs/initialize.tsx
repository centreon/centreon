import { SnackbarProvider } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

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
import EngineStatistics from '..';
import {
  engineStatisticsEndpoint,
  engineStatisticsPollersEndpoint
} from '../api/endpoints';
import { centralId, centralStatistics } from './statistics';

export const interceptCentral = (
  statistics: object,
  statusCode: 200 | 404 | 500 = 200
): void => {
  interceptAPIRequest({
    alias: 'getCentral',
    method: Method.GET,
    path: `**/api${engineStatisticsEndpoint}/${centralId}**`,
    response:
      statusCode === 200 ? statistics : { code: statusCode, message: 'Failed' },
    statusCode
  });
};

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
}

const initialize = ({
  allowedPages = everyPage,
  central = centralStatistics,
  centralStatus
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
  store.set(userAtom, {
    ...store.get(userAtom),
    locale: 'en_US',
    timezone: 'Europe/Paris'
  });

  interceptCentral(central, centralStatus);
  interceptAPIRequest({
    alias: 'getPollers',
    method: Method.GET,
    path: `**/api${engineStatisticsPollersEndpoint}`,
    response: {
      member: [{ id: centralId, is_local: true, name: 'Central' }],
      totalItems: 1
    }
  });

  // A client of its own, so no cache leaks from one test to the next.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  window.history.replaceState(null, '', routeMap.engineStatistics);

  return render(
    <BrowserRouter>
      <SnackbarProvider>
        <QueryClientProvider client={queryClient}>
          <Provider store={store}>
            <div className="h-screen">
              <EngineStatistics />
            </div>
          </Provider>
        </QueryClientProvider>
      </SnackbarProvider>
    </BrowserRouter>
  );
};

export default initialize;
