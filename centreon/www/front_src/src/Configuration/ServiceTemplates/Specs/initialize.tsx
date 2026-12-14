import { SnackbarProvider } from '@centreon/ui';
import {
  defaultLimitPerPageAtom,
  intervalLengthAtom,
  isAdditiveInheritanceEnabledAtom,
  type PlatformFeatures,
  platformFeaturesAtom,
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
import {
  emptyListingResponse,
  getFormSelectorResponses,
  getListingResponse,
  getServiceTemplateResponse
} from './utils';

interface Props {
  // The server refuses the name of a template it saves, as already taken.
  hasNameConflict?: boolean;
  hasWriteAccess?: boolean;
  intervalLength?: number;
  isAdditiveInheritanceEnabled?: boolean;
  isCloudPlatform?: boolean;
  isEmpty?: boolean;
  // The templates whose partial update the server refuses.
  patchFails?: Array<number>;
  search?: string;
}

const nameConflict = {
  response: { code: 409, message: 'The name is already used' },
  statusCode: 409
};

const updateRefused = {
  response: { code: 422, message: 'Update refused' },
  statusCode: 422
};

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
  hasNameConflict = false,
  hasWriteAccess = true,
  intervalLength = 60,
  isAdditiveInheritanceEnabled = false,
  isCloudPlatform = false,
  isEmpty = false,
  patchFails = [],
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
  store.set(platformFeaturesAtom, { isCloudPlatform } as PlatformFeatures);
  store.set(isAdditiveInheritanceEnabledAtom, isAdditiveInheritanceEnabled);

  interceptAPIRequest({
    alias: 'getAllServiceTemplates',
    method: Method.GET,
    path: `**${serviceTemplatesListEndpoint}?**`,
    response: isEmpty ? emptyListingResponse : getListingResponse()
  });

  // No body on success, as the server answers a partial update.
  const getPatchAnswer = (id: number) => {
    if (hasNameConflict) {
      return nameConflict;
    }

    return patchFails.includes(id) ? updateRefused : { statusCode: 204 };
  };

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
    interceptAPIRequest({
      alias: `updateServiceTemplate${id}`,
      method: Method.PATCH,
      path: `**${getServiceTemplateEndpoint({ id })}`,
      ...getPatchAnswer(id)
    });
  });

  // Every template the listing names opens the form: its rows and their
  // parents.
  [1, 2, 3, 4].forEach((id) => {
    interceptAPIRequest({
      alias: `getServiceTemplate${id}`,
      method: Method.GET,
      path: `**${getServiceTemplateEndpoint({ id })}`,
      response: getServiceTemplateResponse(id)
    });
  });

  interceptAPIRequest({
    alias: 'createServiceTemplate',
    method: Method.POST,
    path: `**${serviceTemplatesListEndpoint}`,
    ...(hasNameConflict
      ? nameConflict
      : { response: { id: 5, name: 'new-template' }, statusCode: 201 })
  });

  // The form's selectors.
  Object.entries(getFormSelectorResponses()).forEach(([path, response]) => {
    interceptAPIRequest({
      alias: `getForm-${path.split('/').pop()}`,
      method: Method.GET,
      path: `**${path}?**`,
      response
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
