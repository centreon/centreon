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
import ActionAccesses from '..';
import {
  accessGroupsEndpoint,
  actionAccessesEndpoint,
  actionsEndpoint,
  duplicateActionAccessesEndpoint,
  getActionAccessEndpoint
} from '../api/endpoints';
import { columnsAtomKey, filtersAtomKey } from '../utils';
import {
  accessGroup,
  actions,
  buildListingResponse,
  getDetailResponse,
  rows
} from './utils';

interface Props {
  hasWriteAccess?: boolean;
  areActionsRefused?: boolean;
  isAdmin?: boolean;
  isEmpty?: boolean;
  isNameTaken?: boolean;
  isPatchRefused?: boolean;
}

const initialize = ({
  hasWriteAccess = true,
  areActionsRefused = false,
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
    administration_action_access_write: hasWriteAccess
  } as UserPermissions);
  store.set(userAtom, { ...store.get(userAtom), isAdmin });
  store.set(defaultLimitPerPageAtom, 10);

  interceptAPIRequest({
    alias: 'getActionAccesses',
    method: Method.GET,
    path: `**${actionAccessesEndpoint}?**`,
    response: buildListingResponse(isEmpty ? [] : rows)
  });

  rows.forEach(({ id }) => {
    interceptAPIRequest({
      alias: `getActionAccess${id}`,
      method: Method.GET,
      path: `**${getActionAccessEndpoint({ id })}`,
      response: getDetailResponse(id)
    });

    interceptRequest(
      Method.PATCH,
      `**${getActionAccessEndpoint({ id })}`,
      () =>
        isPatchRefused
          ? HttpResponse.json(
              { code: 403, message: 'Refused' },
              { status: 403 }
            )
          : HttpResponse.json(getDetailResponse(id)),
      `patchActionAccess${id}`
    );

    interceptRequest(
      Method.DELETE,
      `**${getActionAccessEndpoint({ id })}`,
      () => new HttpResponse(null, { status: 204 }),
      `deleteActionAccess${id}`
    );
  });

  interceptAPIRequest({
    alias: 'getAccessRules',
    method: Method.GET,
    path: `**${accessGroupsEndpoint}**`,
    response: buildListingResponse([accessGroup])
  });

  interceptAPIRequest({
    alias: 'getActions',
    method: Method.GET,
    path: `**${actionsEndpoint}`,
    response: areActionsRefused
      ? { code: 500, message: 'Failure' }
      : buildListingResponse(actions),
    statusCode: areActionsRefused ? 500 : 200
  });

  interceptAPIRequest({
    alias: 'createActionAccess',
    method: Method.POST,
    path: `**${actionAccessesEndpoint}`,
    response: isNameTaken
      ? { code: 409, message: 'Taken' }
      : getDetailResponse(1),
    statusCode: isNameTaken ? 409 : 201
  });

  interceptAPIRequest({
    alias: 'duplicateActionAccesses',
    method: Method.POST,
    path: `**${duplicateActionAccessesEndpoint}`,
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
              <ActionAccesses />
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

  await waitForRequest('@getActionAccesses');
  await screen.findByText('Operators');
};

export const getPanel = (): Promise<HTMLElement> =>
  screen.findByTestId(panelDataTestIds.content);

export const openRow = async (name: string, id: number): Promise<void> => {
  await userEvent.click(await screen.findByText(name));
  await waitForRequest(`@getActionAccess${id}`);
};

export const openCreationForm = async (): Promise<void> => {
  await userEvent.click(await screen.findByTestId('add-resource'));
  await getPanel();
};
