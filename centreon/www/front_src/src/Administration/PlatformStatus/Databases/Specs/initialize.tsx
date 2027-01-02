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
import Databases from '..';
import { databasesEndpoint } from '../api/endpoints';
import { healthyDatabases } from './databases';

export const interceptDatabases = (
  databases: object,
  statusCode: 200 | 500 = 200
): void => {
  interceptAPIRequest({
    alias: 'getDatabases',
    method: Method.GET,
    path: `**/api${databasesEndpoint}`,
    response:
      statusCode === 200 ? databases : { code: statusCode, message: 'Failed' },
    statusCode
  });
};

interface Props {
  canOpenParameters?: boolean;
  databases?: object;
  statusCode?: 200 | 500;
}

const initialize = ({
  canOpenParameters = true,
  databases = healthyDatabases,
  statusCode
}: Props = {}): RenderResult => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  const store = createStore();
  store.set(navigationAtom, {
    result: canOpenParameters ? [{ label: 'Parameters', page: '50118' }] : [],
    status: true
  });
  store.set(userAtom, {
    ...store.get(userAtom),
    locale: 'en_US',
    timezone: 'UTC'
  });
  interceptDatabases(databases, statusCode);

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
              <Databases />
            </div>
          </Provider>
        </QueryClientProvider>
      </SnackbarProvider>
    </BrowserRouter>
  );
};

export default initialize;
