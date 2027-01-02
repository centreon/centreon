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

import navigationAtom from '../../../Navigation/navigationAtoms';
import routeMap from '../../../reactRoutes/routeMap';
import AccessOverview from '..';
import { accessOverviewEndpoint } from '../api/endpoints';
import { buildOverview, buildUserAccess } from './overview';

export const interceptOverview = (
  overview: object,
  statusCode: 200 | 500 = 200
): void => {
  interceptAPIRequest({
    alias: 'getOverview',
    method: Method.GET,
    path: `**/api${accessOverviewEndpoint}`,
    response: overview,
    statusCode
  });
};

interface Props {
  isAdmin?: boolean;
  overview?: object;
  statusCode?: 200 | 500;
  userAccess?: object;
  userStatusCode?: 200 | 500;
}

const initialize = ({
  isAdmin = true,
  overview = buildOverview(),
  statusCode,
  userAccess = buildUserAccess(),
  userStatusCode = 200
}: Props = {}): RenderResult => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  const store = createStore();
  store.set(navigationAtom, {
    result: [
      { is_react: true, label: 'Overview', url: routeMap.accessOverview },
      { is_react: true, label: 'Rules', url: routeMap.accessGroups }
    ],
    status: true
  });
  store.set(userAtom, {
    ...store.get(userAtom),
    isAdmin,
    locale: 'en_US',
    timezone: 'UTC'
  });

  interceptOverview(overview, statusCode);
  interceptAPIRequest({
    alias: 'getUserAccess',
    method: Method.GET,
    path: `**/api${accessOverviewEndpoint}/users/7`,
    response: userAccess,
    statusCode: userStatusCode
  });
  interceptAPIRequest({
    alias: 'getUsers',
    method: Method.GET,
    path: '**/administration/access_groups/contacts**',
    response: { member: [{ id: 7, name: 'emma' }], totalItems: 1 }
  });
  interceptAPIRequest({
    alias: 'reload',
    method: Method.POST,
    path: '**/administration/access_rules_reload',
    response: {},
    statusCode: 200
  });

  // A client of its own, so no cache leaks from one test to the next.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  return render(
    <BrowserRouter>
      <SnackbarProvider>
        <QueryClientProvider client={queryClient}>
          <Provider store={store}>
            <div className="h-screen">
              <AccessOverview />
            </div>
          </Provider>
        </QueryClientProvider>
      </SnackbarProvider>
    </BrowserRouter>
  );
};

export default initialize;
