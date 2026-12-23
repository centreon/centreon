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
import MenuAccesses from '..';
import {
  accessGroupsEndpoint,
  duplicateMenuAccessesEndpoint,
  getMenuAccessEndpoint,
  menuAccessesEndpoint,
  pagesEndpoint
} from '../api/endpoints';
import { columnsAtomKey, filtersAtomKey } from '../utils';
import {
  accessGroup,
  buildListingResponse,
  getDetailResponse,
  pages,
  rows
} from './utils';

interface Props {
  hasWriteAccess?: boolean;
  arePagesRefused?: boolean;
  isAdmin?: boolean;
  isEmpty?: boolean;
  isNameTaken?: boolean;
  isPatchRefused?: boolean;
}

const initialize = ({
  hasWriteAccess = true,
  arePagesRefused = false,
  isAdmin = false,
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
    administration_menu_access_write: hasWriteAccess
  } as UserPermissions);
  store.set(userAtom, { ...store.get(userAtom), isAdmin });
  store.set(defaultLimitPerPageAtom, 10);

  interceptAPIRequest({
    alias: 'getMenuAccesses',
    method: Method.GET,
    path: `**${menuAccessesEndpoint}?**`,
    response: buildListingResponse(isEmpty ? [] : rows)
  });

  rows.forEach(({ id }) => {
    interceptAPIRequest({
      alias: `getMenuAccess${id}`,
      method: Method.GET,
      path: `**${getMenuAccessEndpoint({ id })}`,
      response: getDetailResponse(id)
    });

    interceptRequest(
      Method.PATCH,
      `**${getMenuAccessEndpoint({ id })}`,
      () =>
        isPatchRefused
          ? HttpResponse.json(
              { code: 403, message: 'Refused' },
              { status: 403 }
            )
          : HttpResponse.json(getDetailResponse(id)),
      `patchMenuAccess${id}`
    );

    interceptRequest(
      Method.DELETE,
      `**${getMenuAccessEndpoint({ id })}`,
      () => new HttpResponse(null, { status: 204 }),
      `deleteMenuAccess${id}`
    );
  });

  interceptAPIRequest({
    alias: 'getAccessRules',
    method: Method.GET,
    path: `**${accessGroupsEndpoint}**`,
    response: buildListingResponse([accessGroup])
  });

  interceptAPIRequest({
    alias: 'getPages',
    method: Method.GET,
    path: `**${pagesEndpoint}`,
    response: arePagesRefused
      ? { code: 500, message: 'Failure' }
      : buildListingResponse(pages),
    statusCode: arePagesRefused ? 500 : 200
  });

  interceptAPIRequest({
    alias: 'createMenuAccess',
    method: Method.POST,
    path: `**${menuAccessesEndpoint}`,
    response: isNameTaken
      ? { code: 409, message: 'Taken' }
      : getDetailResponse(1),
    statusCode: isNameTaken ? 409 : 201
  });

  interceptAPIRequest({
    alias: 'duplicateMenuAccesses',
    method: Method.POST,
    path: `**${duplicateMenuAccessesEndpoint}`,
    response: buildListingResponse([
      { copy_id: 4, message: 'Duplicated', status: 204 }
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
              <MenuAccesses />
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

  await waitForRequest('@getMenuAccesses');
  await screen.findByText('Operators');
};

export const getPanel = (): Promise<HTMLElement> =>
  screen.findByTestId(panelDataTestIds.content);

export const openRow = async (name: string, id: number): Promise<void> => {
  await userEvent.click(await screen.findByText(name));
  await waitForRequest(`@getMenuAccess${id}`);
};

export const openCreationForm = async (): Promise<void> => {
  await userEvent.click(await screen.findByTestId('add-resource'));
  await getPanel();
};
