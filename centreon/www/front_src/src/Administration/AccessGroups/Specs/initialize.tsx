import { SnackbarProvider } from '@centreon/ui';
import {
  defaultLimitPerPageAtom,
  type UserPermissions,
  userAtom,
  userPermissionsAtom
} from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import {
  interceptAPIRequest,
  interceptRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { render } from '@test-setup/render';
import { type RenderResult, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { HttpResponse } from 'msw';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter as Router } from 'react-router';

import { panelDataTestIds } from '../../../Configuration/ConfigurationBase/Panel/dataTestIds';
import AccessGroups from '..';
import {
  accessGroupsEndpoint,
  duplicateAccessGroupsEndpoint,
  getAccessGroupEndpoint
} from '../api/endpoints';
import { columnsAtomKey, filtersAtomKey } from '../utils';
import {
  buildListingResponse,
  choices,
  getDetailResponse,
  rows
} from './utils';

interface Props {
  hasWriteAccess?: boolean;
  isAdmin?: boolean;
  isCopyPartial?: boolean;
  isEmpty?: boolean;
  isNameTaken?: boolean;
  isPatchRefused?: boolean;
}

const initialize = ({
  hasWriteAccess = true,
  isAdmin = false,
  isCopyPartial = false,
  isEmpty = false,
  isNameTaken = false,
  isPatchRefused = false
}: Props = {}): RenderResult => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  // The form is URL-driven, the listing state survives in the storage, and
  // the page is not reloaded between tests.
  window.history.pushState({}, '', window.location.pathname);
  localStorage.removeItem(filtersAtomKey);
  localStorage.removeItem(columnsAtomKey);

  const store = createStore();

  store.set(userPermissionsAtom, {
    administration_access_group_write: hasWriteAccess
  } as UserPermissions);
  store.set(userAtom, { ...store.get(userAtom), isAdmin });
  store.set(defaultLimitPerPageAtom, 10);

  interceptAPIRequest({
    alias: 'getAccessGroups',
    method: Method.GET,
    path: `**${accessGroupsEndpoint}?**`,
    response: buildListingResponse(isEmpty ? [] : rows)
  });

  rows.forEach(({ id }) => {
    interceptAPIRequest({
      alias: `getAccessGroup${id}`,
      method: Method.GET,
      path: `**${getAccessGroupEndpoint({ id })}`,
      response: getDetailResponse(id)
    });

    interceptRequest(
      Method.PATCH,
      `**${getAccessGroupEndpoint({ id })}`,
      () =>
        isPatchRefused
          ? HttpResponse.json(
              { code: 403, message: 'Refused' },
              { status: 403 }
            )
          : HttpResponse.json(getDetailResponse(id)),
      `patchAccessGroup${id}`
    );

    interceptRequest(
      Method.DELETE,
      `**${getAccessGroupEndpoint({ id })}`,
      () => new HttpResponse(null, { status: 204 }),
      `deleteAccessGroup${id}`
    );
  });

  Object.entries(choices).forEach(([selector, choice]) => {
    interceptAPIRequest({
      alias: `get_${selector}`,
      method: Method.GET,
      path: `**${accessGroupsEndpoint}/${selector}**`,
      response: buildListingResponse([choice])
    });
  });

  interceptAPIRequest({
    alias: 'createAccessGroup',
    method: Method.POST,
    path: `**${accessGroupsEndpoint}`,
    response: isNameTaken
      ? { code: 409, message: 'Taken' }
      : getDetailResponse(1),
    statusCode: isNameTaken ? 409 : 201
  });

  interceptAPIRequest({
    alias: 'duplicateAccessGroups',
    method: Method.POST,
    path: `**${duplicateAccessGroupsEndpoint}`,
    response: buildListingResponse([
      { copy_id: 4, message: 'Duplicated', status: 204 },
      ...(isCopyPartial
        ? [{ message: 'Name too long', source_id: 2, status: 422 }]
        : [])
    ])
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
              <AccessGroups />
            </div>
          </Provider>
        </QueryClientProvider>
      </SnackbarProvider>
    </Router>
  );
};

export default initialize;

export const initializeListing = async (props: Props = {}): Promise<void> => {
  initialize(props);

  await waitForRequest('@getAccessGroups');
  await screen.findByText('Operators');
};

export const getPanel = (): Promise<HTMLElement> =>
  screen.findByTestId(panelDataTestIds.content);

export const openRow = async (name: string, id: number): Promise<void> => {
  await userEvent.click(await screen.findByText(name));
  await waitForRequest(`@getAccessGroup${id}`);
};

export const openCreationForm = async (): Promise<void> => {
  await userEvent.click(await screen.findByTestId('add-resource'));
  await getPanel();
};
