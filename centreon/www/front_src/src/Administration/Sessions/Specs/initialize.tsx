import { SnackbarProvider } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptAPIRequest, interceptRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import type { RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter as Router } from 'react-router';

import navigationAtom from '../../../Navigation/navigationAtoms';
import Sessions from '..';
import {
  getLdapSynchronizationEndpoint,
  sessionsEndpoint
} from '../api/endpoints';
import { adminUserId, getSessionsResponse, ldapUserId } from './utils';

export interface InitializeProps {
  // The menu pages the user browsing the page may open.
  allowedPages?: Array<string>;
  // Whether the user browsing the page has the read-write access to it.
  canWrite?: boolean;
  // Whether the user browsing the page is an administrator.
  isAdmin?: boolean;
  // LDAP authentication is disabled: the listing grants no LDAP
  // synchronization.
  isLdapAuthenticationDisabled?: boolean;
  // The listing answers an error.
  listFails?: boolean;
  // The logout answers 403, as when a non-administrator targets an
  // administrator.
  logoutRefused?: boolean;
  // The LDAP synchronization answers 403, as when LDAP authentication was
  // disabled after the listing loaded.
  ldapSynchronizationRefused?: boolean;
  // The user browsing the page.
  viewerId?: number;
  // The listing also has a Cloud administrator.
  withCloudAdministrator?: boolean;
  // The listing also has an administrator who logs in through LDAP.
  withLdapAdministrator?: boolean;
}

// Configuration > Users > Contacts / Users, the contact forms.
export const contactsPage = '60301';

// The API's own words.
export const logoutRefusedMessage =
  'You are not allowed to disconnect this user';
export const ldapSynchronizationRefusedMessage =
  'You are not allowed to request an LDAP synchronization of this user';

const initialize = ({
  allowedPages = [contactsPage],
  canWrite = false,
  isAdmin = true,
  isLdapAuthenticationDisabled = false,
  listFails = false,
  logoutRefused = false,
  ldapSynchronizationRefused = false,
  viewerId = adminUserId,
  withCloudAdministrator = false,
  withLdapAdministrator = false
}: InitializeProps = {}): RenderResult & { renderPage: () => RenderResult } => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  const store = createStore();
  store.set(userAtom, {
    ...store.get(userAtom),
    id: viewerId,
    isAdmin,
    locale: 'en_US',
    timezone: 'Europe/Paris'
  });

  store.set(navigationAtom, {
    result: allowedPages.map((page) => ({
      is_react: false,
      label: page,
      page,
      url: `./main.php?p=${page}`
    })),
    status: true
  });

  interceptAPIRequest({
    alias: 'getSessions',
    method: Method.GET,
    path: `**${sessionsEndpoint}`,
    response: listFails
      ? { code: 500, message: 'Internal error' }
      : getSessionsResponse({
          canWrite,
          isAdmin,
          isLdapAuthenticationDisabled,
          viewerId,
          withCloudAdministrator,
          withLdapAdministrator
        }),
    statusCode: listFails ? 500 : 200
  });

  interceptAPIRequest({
    alias: 'logoutUser',
    method: Method.DELETE,
    path: `**${sessionsEndpoint}/users/*`,
    response: logoutRefused
      ? { code: 403, message: logoutRefusedMessage }
      : undefined,
    statusCode: logoutRefused ? 403 : 204
  });

  interceptAPIRequest({
    alias: 'requestLdapSynchronization',
    method: Method.POST,
    path: `**${getLdapSynchronizationEndpoint({ userId: ldapUserId })}`,
    response: ldapSynchronizationRefused
      ? { code: 403, message: ldapSynchronizationRefusedMessage }
      : undefined,
    statusCode: ldapSynchronizationRefused ? 403 : 204
  });

  // The page alone, over the store the app keeps across pages.
  const renderPage = (): RenderResult => {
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
                <Sessions />
              </div>
            </Provider>
          </QueryClientProvider>
        </SnackbarProvider>
      </Router>
    );
  };

  return { ...renderPage(), renderPage };
};

// Once the LDAP user's sessions ended, the listing answers without them,
// after the given delay.
export const listWithoutLdapUser = (delay?: number): void => {
  interceptAPIRequest({
    alias: 'getSessions',
    delay,
    method: Method.GET,
    path: `**${sessionsEndpoint}`,
    response: getSessionsResponse({
      canWrite: false,
      isAdmin: true,
      viewerId: adminUserId,
      withoutLdapUser: true
    })
  });
};

// Answers after which the action may have been committed: a server error,
// or an answer a proxy or a crashed PHP may send.
export const unconfirmedAnswers: Record<string, () => Response> = {
  'a bad gateway': () =>
    new Response(JSON.stringify({ code: 502, message: 'Bad Gateway' }), {
      headers: { 'Content-Type': 'application/json' },
      status: 502
    }),
  'an empty server error': () => new Response(null, { status: 500 }),
  'an HTML error page': () =>
    new Response('<html><body>Internal error</body></html>', {
      headers: { 'Content-Type': 'text/html' },
      status: 500
    }),
  'an HTML page': () =>
    new Response('<html><body>Maintenance</body></html>', {
      headers: { 'Content-Type': 'text/html' },
      status: 200
    }),
  'an internal error': () =>
    new Response(JSON.stringify({ code: 500, message: 'Internal error' }), {
      headers: { 'Content-Type': 'application/json' },
      status: 500
    })
};

// What the API client would show of those answers: the page shows none of
// it, only that the action is unconfirmed.
export const unconfirmedAnswerMessages = [
  'Bad Gateway',
  'Internal error',
  'Something went wrong'
];

export const answerLogoutWith = (answer: () => Response): void => {
  interceptRequest(
    Method.DELETE,
    `**${sessionsEndpoint}/users/*`,
    () => answer(),
    'logoutUser'
  );
};

export const answerLdapSynchronizationWith = (answer: () => Response): void => {
  interceptRequest(
    Method.POST,
    `**${getLdapSynchronizationEndpoint({ userId: ldapUserId })}`,
    () => answer(),
    'requestLdapSynchronization'
  );
};

// The next loads of the listing answer as the API does to an administrator,
// or fail.
export const answerListing = ({ fails = false } = {}): void => {
  interceptAPIRequest({
    alias: 'getSessions',
    method: Method.GET,
    path: `**${sessionsEndpoint}`,
    response: fails
      ? { code: 500, message: 'Internal error' }
      : getSessionsResponse({
          canWrite: false,
          isAdmin: true,
          viewerId: adminUserId
        }),
    statusCode: fails ? 500 : 200
  });
};

export default initialize;
