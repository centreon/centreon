import { SnackbarProvider } from '@centreon/ui';
import {
  defaultLimitPerPageAtom,
  intervalLengthAtom,
  type UserPermissions,
  userPermissionsAtom
} from '@centreon/ui-context';

import {
  QueryCache,
  QueryClient,
  QueryClientProvider
} from '@tanstack/react-query';
import { interceptAPIRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import type { RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter as Router } from 'react-router';

import ServiceTemplates from '..';
import {
  getDuplicateServiceTemplateEndpoint,
  getServiceTemplateEndpoint,
  serviceTemplatesListEndpoint
} from '../api/endpoints';
import { emptyListingResponse, getListingResponse } from './utils';

interface Props {
  hasWriteAccess?: boolean;
  intervalLength?: number;
  isEmpty?: boolean;
  search?: string;
}

interface InitializeResult extends RenderResult {
  // Failed queries by key, including ones that never sent a request.
  queryErrors: Array<{ error: Error; queryKey: ReadonlyArray<unknown> }>;
  store: ReturnType<typeof createStore>;
}

// The header cells carry no role: their labels, in order, read from the head.
export const getHeaderLabels = (): Array<string | null> =>
  Array.from(
    document.querySelectorAll('.MuiTableHead-root .MuiTypography-root')
  ).map(({ textContent }) => textContent);

const initialize = ({
  hasWriteAccess = true,
  intervalLength = 60,
  isEmpty = false,
  search = ''
}: Props = {}): InitializeResult => {
  i18next.use(initReactI18next).init({
    lng: 'en',
    resources: {}
  });

  // The form is URL-driven, and the page is not reloaded between tests.
  window.history.pushState({}, '', `${window.location.pathname}${search}`);

  const store = createStore();

  // Only what the module reads.
  store.set(userPermissionsAtom, {
    configuration_service_template_write: hasWriteAccess
  } as UserPermissions);
  store.set(defaultLimitPerPageAtom, 10);
  store.set(intervalLengthAtom, intervalLength);

  interceptAPIRequest({
    alias: 'getAllServiceTemplates',
    method: Method.GET,
    path: `**${serviceTemplatesListEndpoint}?**`,
    response: isEmpty ? emptyListingResponse : getListingResponse()
  });

  // Every row, the locked one included: a write to it must show in the calls.
  [1, 2, 3].forEach((id) => {
    interceptAPIRequest({
      alias: `deleteServiceTemplate${id}`,
      method: Method.DELETE,
      path: `**${getServiceTemplateEndpoint({ id })}`,
      response: {}
    });
    interceptAPIRequest({
      alias: `duplicateServiceTemplate${id}`,
      method: Method.POST,
      path: `**${getDuplicateServiceTemplateEndpoint({ id })}`,
      response: {}
    });
  });

  const queryErrors: InitializeResult['queryErrors'] = [];

  // A client of its own, so no cache leaks from one test to the next.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } },
    queryCache: new QueryCache({
      onError: (error, { queryKey }) => {
        queryErrors.push({ error, queryKey });
      }
    })
  });

  const renderResult = render(
    <Router>
      <SnackbarProvider>
        <QueryClientProvider client={queryClient}>
          <Provider store={store}>
            <div className="h-screen">
              <ServiceTemplates />
            </div>
          </Provider>
        </QueryClientProvider>
      </SnackbarProvider>
    </Router>
  );

  return { ...renderResult, queryErrors, store };
};

export default initialize;
