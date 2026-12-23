import { SnackbarProvider } from '@centreon/ui';
import {
  type UserPermissions,
  userAtom,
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

import AccessRulesReload from '..';
import {
  accessRulesReloadEndpoint,
  connectedUsersEndpoint
} from '../api/endpoints';

interface Props {
  hasFailed?: boolean;
  hasWriteAccess?: boolean;
  isEmpty?: boolean;
  isReloadRefused?: boolean;
  unreadableReload?: 'empty' | 'html';
}

export const users = [
  {
    id: 11,
    is_reload_pending: false,
    last_activity: '2026-03-02T10:15:00+00:00',
    name: "alice d'arc",
    sessions_count: 2
  },
  {
    id: 12,
    is_reload_pending: true,
    last_activity: null,
    name: 'bob',
    sessions_count: 1
  }
];

export const interceptUsers = ({
  hasFailed = false,
  isEmpty = false,
  isEveryonePending = false,
  userIds = users.map(({ id }) => id)
}: Pick<Props, 'hasFailed' | 'isEmpty'> & {
  isEveryonePending?: boolean;
  userIds?: Array<number>;
} = {}): void => {
  const member = isEmpty
    ? []
    : users
        .filter(({ id }) => userIds.includes(id))
        .map((user) => ({
          ...user,
          is_reload_pending: user.is_reload_pending || isEveryonePending
        }));

  interceptAPIRequest({
    alias: 'getUsers',
    method: Method.GET,
    path: `**${connectedUsersEndpoint}`,
    response: hasFailed
      ? { code: 500, message: 'Internal error' }
      : { member, totalItems: member.length },
    statusCode: hasFailed ? 500 : 200
  });
};

const initialize = ({
  hasFailed,
  hasWriteAccess = true,
  isEmpty,
  isReloadRefused = false,
  unreadableReload
}: Props = {}): RenderResult => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  const store = createStore();
  store.set(userPermissionsAtom, {
    administration_access_rules_reload_write: hasWriteAccess
  } as UserPermissions);
  store.set(userAtom, {
    ...store.get(userAtom),
    locale: 'en_US',
    timezone: 'Europe/Paris'
  });

  interceptUsers({ hasFailed, isEmpty });

  interceptAPIRequest({
    alias: 'reload',
    method: Method.POST,
    path: `**${accessRulesReloadEndpoint}`,
    response: isReloadRefused ? { code: 403, message: 'Refused' } : undefined,
    statusCode: isReloadRefused ? 403 : 204
  });

  if (unreadableReload) {
    interceptRequest(
      Method.POST,
      `**${accessRulesReloadEndpoint}`,
      () =>
        unreadableReload === 'html'
          ? HttpResponse.html('<h1>Bad Gateway</h1>', { status: 502 })
          : new HttpResponse(null, { status: 502 }),
      'reload'
    );
  }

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
              <AccessRulesReload />
            </div>
          </Provider>
        </QueryClientProvider>
      </SnackbarProvider>
    </Router>
  );
};

export default initialize;
