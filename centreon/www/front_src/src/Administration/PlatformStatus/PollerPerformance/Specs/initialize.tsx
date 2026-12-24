import { SnackbarProvider } from '@centreon/ui';
import {
  refreshIntervalAtom,
  type UserPermissions,
  userAtom,
  userPermissionsAtom
} from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptAPIRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import type { RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter, Route, Routes } from 'react-router';

import navigationAtom from '../../../../Navigation/navigationAtoms';
import routeMap from '../../../../reactRoutes/routeMap';
import { getBrokerStatisticsEndpoint } from '../../BrokerStatistics/api/endpoints';
import { pollerStatistics } from '../../BrokerStatistics/Specs/statistics';
import { engineStatisticsEndpoint } from '../../EngineStatistics/api/endpoints';
import { centralStatistics } from '../../EngineStatistics/Specs/statistics';
import PollerPerformance from '..';
import { pollerPerformanceEndpoint } from '../api/endpoints';
import { centralId, performance, pollerId } from './performance';

export const interceptPerformance = (
  response: object,
  statusCode: 200 | 500 = 200
): void => {
  interceptAPIRequest({
    alias: 'getPerformance',
    method: Method.GET,
    path: `**/api${pollerPerformanceEndpoint}`,
    response:
      statusCode === 200 ? response : { code: statusCode, message: 'Failed' },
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
  canEditPollers?: boolean;
  // what the menu gives access to: every page unless told
  allowedPages?: Array<string>;
  // the query of the URL the page opens at
  query?: string;
  response?: object;
  statusCode?: 200 | 500;
}

const initialize = ({
  allowedPages = everyPage,
  canEditPollers = true,
  query = '',
  response = performance,
  statusCode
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
  store.set(userPermissionsAtom, {
    create_edit_poller_cfg: canEditPollers
  } as UserPermissions);
  store.set(refreshIntervalAtom, 3600);
  store.set(userAtom, {
    ...store.get(userAtom),
    locale: 'en_US',
    timezone: 'Europe/Paris'
  });

  interceptPerformance(response, statusCode);
  for (const id of [centralId, pollerId]) {
    interceptAPIRequest({
      alias: 'getEngine',
      method: Method.GET,
      path: `**/api${engineStatisticsEndpoint}/${id}**`,
      response: { ...centralStatistics, poller_id: id }
    });
    interceptAPIRequest({
      alias: 'getBroker',
      method: Method.GET,
      path: `**/api${getBrokerStatisticsEndpoint(id)}`,
      response: { ...pollerStatistics, poller_id: id }
    });
  }

  // A client of its own, so no cache leaks from one test to the next.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  window.history.replaceState(
    null,
    '',
    `${routeMap.pollerPerformance}${query}`
  );

  return render(
    <BrowserRouter>
      <SnackbarProvider>
        <QueryClientProvider client={queryClient}>
          <Provider store={store}>
            <div className="h-screen">
              {/* as in the app, which gives its pages the path alone */}
              <Routes location={routeMap.pollerPerformance}>
                <Route
                  element={<PollerPerformance />}
                  path={routeMap.pollerPerformance}
                />
              </Routes>
            </div>
          </Provider>
        </QueryClientProvider>
      </SnackbarProvider>
    </BrowserRouter>
  );
};

export default initialize;
