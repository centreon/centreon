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
  resourceAccessRulesEndpoint,
  serviceGroupServicesEndpoint,
  serviceGroupServiceTemplatesEndpoint,
  serviceGroupsListEndpoint
} from '../api/endpoints';
import {
  emptyListingResponse,
  getListingResponse,
  getServiceGroupResponse,
  resourceAccessRulesResponse,
  servicesSelectorResponse,
  serviceTemplatesSelectorResponse
} from './utils';

export const serviceGroupIds = [1, 2, 3];

interface WriteFailure {
  message: string;
  statusCode: number;
}

interface Props {
  // The groups whose delete the API refuses.
  deleteFails?: Array<number>;
  hasWriteAccess?: boolean;
  isCloudPlatform?: boolean;
  isEmpty?: boolean;
  listingResponse?: object;
  // How the API refuses the create and the update; both succeed when left out.
  writeFailure?: WriteFailure;
  // A deep link, such as `?mode=edit&id=1`.
  searchParams?: string;
}

const refuse = ({ message, statusCode }: WriteFailure) =>
  HttpResponse.json({ code: statusCode, message }, { status: statusCode });

const initialize = ({
  deleteFails = [],
  hasWriteAccess = true,
  isCloudPlatform = false,
  isEmpty = false,
  listingResponse,
  searchParams = '',
  writeFailure
}: Props = {}): RenderResult => {
  i18next.use(initReactI18next).init({
    lng: 'en',
    resources: {}
  });

  // The form is URL-driven, and the page is not reloaded between tests.
  window.history.pushState(
    {},
    '',
    `${window.location.pathname}${searchParams}`
  );

  const store = createStore();

  // Only what the module reads.
  store.set(userPermissionsAtom, {
    configuration_service_group_write: hasWriteAccess
  } as UserPermissions);
  store.set(defaultLimitPerPageAtom, 10);
  store.set(platformFeaturesAtom, {
    isCloudPlatform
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
      response: getServiceGroupResponse(id, { isCloudPlatform })
    });

    interceptRequest(
      Method.PATCH,
      `**${getServiceGroupEndpoint({ id })}`,
      () =>
        writeFailure
          ? refuse(writeFailure)
          : new HttpResponse(null, { status: 204 }),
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

  interceptRequest(
    Method.POST,
    `**${serviceGroupsListEndpoint}`,
    () =>
      writeFailure
        ? refuse(writeFailure)
        : HttpResponse.json(getServiceGroupResponse(1), { status: 201 }),
    'createServiceGroup'
  );

  interceptAPIRequest({
    alias: 'getServicesSelector',
    method: Method.GET,
    path: `**${serviceGroupServicesEndpoint}?**`,
    response: servicesSelectorResponse
  });

  interceptAPIRequest({
    alias: 'getServiceTemplatesSelector',
    method: Method.GET,
    path: `**${serviceGroupServiceTemplatesEndpoint}?**`,
    response: serviceTemplatesSelectorResponse
  });

  interceptAPIRequest({
    alias: 'getResourceAccessRules',
    method: Method.GET,
    path: `**${resourceAccessRulesEndpoint}?**`,
    response: resourceAccessRulesResponse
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
