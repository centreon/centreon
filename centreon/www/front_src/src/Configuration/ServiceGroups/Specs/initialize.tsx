import { SnackbarProvider } from '@centreon/ui';
import {
  defaultLimitPerPageAtom,
  type PlatformFeatures,
  platformFeaturesAtom,
  type UserPermissions,
  userPermissionsAtom
} from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptAPIRequest, interceptRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import type { RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { HttpResponse } from 'msw';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter as Router } from 'react-router';

import ServiceGroups from '..';
import {
  getDuplicateServiceGroupEndpoint,
  getServiceGroupEndpoint,
  serviceGroupsListEndpoint
} from '../api/endpoints';
import {
  emptyListingResponse,
  getListingResponse,
  getServiceGroupResponse
} from './utils';

export const serviceGroupIds = [1, 2, 3];

interface Props {
  // The groups whose delete the API refuses.
  deleteFails?: Array<number>;
  hasWriteAccess?: boolean;
  isEmpty?: boolean;
  listingResponse?: object;
}

const initialize = ({
  deleteFails = [],
  hasWriteAccess = true,
  isEmpty = false,
  listingResponse
}: Props = {}): RenderResult => {
  i18next.use(initReactI18next).init({
    lng: 'en',
    resources: {}
  });

  // The form is URL-driven, and the page is not reloaded between tests.
  window.history.pushState({}, '', window.location.pathname);

  const store = createStore();

  // Only what the module reads.
  store.set(userPermissionsAtom, {
    configuration_service_group_write: hasWriteAccess
  } as UserPermissions);
  store.set(defaultLimitPerPageAtom, 10);
  store.set(platformFeaturesAtom, {
    isCloudPlatform: false
  } as PlatformFeatures);

  interceptAPIRequest({
    alias: 'getAllServiceGroups',
    method: Method.GET,
    path: `**${serviceGroupsListEndpoint}?**`,
    response:
      listingResponse ?? (isEmpty ? emptyListingResponse : getListingResponse())
  });

  // Every write names one group, so each row has its own intercepts.
  serviceGroupIds.forEach((id) => {
    interceptAPIRequest({
      alias: `getServiceGroup${id}`,
      method: Method.GET,
      path: `**${getServiceGroupEndpoint({ id })}`,
      response: getServiceGroupResponse(id)
    });

    interceptRequest(
      Method.PATCH,
      `**${getServiceGroupEndpoint({ id })}`,
      () => new HttpResponse(null, { status: 204 }),
      `patchServiceGroup${id}`
    );

    interceptRequest(
      Method.DELETE,
      `**${getServiceGroupEndpoint({ id })}`,
      () =>
        deleteFails.includes(id)
          ? HttpResponse.json(
              { code: 403, message: 'Forbidden' },
              { status: 403 }
            )
          : new HttpResponse(null, { status: 204 }),
      `deleteServiceGroup${id}`
    );

    interceptRequest(
      Method.POST,
      `**${getDuplicateServiceGroupEndpoint({ id })}`,
      () => new HttpResponse(null, { status: 204 }),
      `duplicateServiceGroup${id}`
    );
  });

  // A client of its own, so no cache leaks from one test to the next.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  return render(
    <Router>
      <SnackbarProvider>
        <QueryClientProvider client={queryClient}>
          <Provider store={store}>
            <div className="h-screen">
              <ServiceGroups />
            </div>
          </Provider>
        </QueryClientProvider>
      </SnackbarProvider>
    </Router>
  );
};

export default initialize;
