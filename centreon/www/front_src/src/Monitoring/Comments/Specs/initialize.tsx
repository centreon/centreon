import { SnackbarProvider } from '@centreon/ui';
import {
  type Acl,
  aclAtom,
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
import {
  createBrowserRouter,
  type DataRouter,
  Route,
  RouterProvider,
  Routes,
  useLocation
} from 'react-router';

import Comments from '..';
import {
  commentHostsEndpoint,
  commentServicesEndpoint,
  commentsEndpoint,
  getCommentEndpoint
} from '../api/endpoints';
import { filtersAtom, selectedColumnIdsAtom } from '../atoms';
import type { Filters } from '../models';
import {
  defaultFilters,
  filtersStorageKey,
  selectedColumnsStorageKey
} from '../utils';
import {
  commentsResponse,
  emptyCommentsResponse,
  hostChoicesResponse,
  resolvedHostResponse,
  serviceChoicesResponse,
  toCommentsResponse
} from './utils';

type Store = ReturnType<typeof createStore>;

interface Props {
  // How long the add takes to answer, in milliseconds.
  addDelay?: number;
  // The add refused with this status: answered with `addRefusedMessage` for a
  // 403 or a 422, without any body for a 401 or a 503, as a proxy would.
  addFailsWith?: 401 | 403 | 422 | 503;
  canCommentHosts?: boolean;
  canCommentServices?: boolean;
  // The page in read and write mode.
  canWrite?: boolean;
  // The texts of the comments listed, each on a host, instead of the default
  // comments.
  commentTexts?: Array<string>;
  // The comments whose delete the API refuses.
  deleteFails?: Array<number>;
  // The comments whose delete the API forbids (403).
  deleteForbidden?: Array<number>;
  // The comments already gone, whose delete the API answers 404.
  deleteGone?: Array<number>;
  // The rights arrive after the page shows, as on a full page load.
  permissionsArriveLater?: boolean;
  // The filters a previous visit left.
  storedFilters?: Partial<Filters>;
  // The time zone of the user.
  timezone?: string;
  isEmpty?: boolean;
  // The listing answers an error.
  listFails?: boolean;
  // The width of the page, narrower than the window as beside the menu.
  pageWidth?: number;
  // The query string the page opens on.
  search?: string;
  // The columns chosen, in the order they were chosen.
  selectedColumns?: Array<string>;
}

// As the application renders its pages (Main/Provider, components/ReactRouter):
// in a data router, through routes given the pathname only, so the page sees
// a router location without the query string.
const PageRoutes = ({ pageWidth }: { pageWidth?: number }): JSX.Element => {
  const { pathname } = useLocation();

  return (
    <Routes location={pathname}>
      <Route
        element={
          <div style={{ height: '100vh', width: pageWidth }}>
            <Comments />
          </div>
        }
        path="*"
      />
    </Routes>
  );
};

// The router of the previous test, which still listens to the history.
let router: DataRouter | null = null;

export const deleteRefusedMessage =
  'The commands could not be handed to the engines.';
export const deleteForbiddenMessage =
  'You are not allowed to delete this comment.';
export const addRefusedMessage =
  'One or more resources do not exist or are not accessible.';

const initialize = ({
  addDelay,
  addFailsWith,
  canCommentHosts = true,
  canCommentServices = true,
  canWrite = true,
  commentTexts,
  deleteFails = [],
  deleteForbidden = [],
  deleteGone = [],
  permissionsArriveLater = false,
  storedFilters,
  isEmpty = false,
  listFails = false,
  pageWidth,
  search = '',
  selectedColumns,
  timezone
}: Props = {}): RenderResult & {
  grantPermissions: () => void;
  store: Store;
} => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  // The listing state survives reloads through the storage, and the page is
  // not reloaded between tests.
  localStorage.removeItem(filtersStorageKey);
  localStorage.removeItem(selectedColumnsStorageKey);
  window.history.pushState({}, '', `${window.location.pathname}${search}`);

  const store = createStore();
  const grantPermissions = (): void => {
    store.set(userPermissionsAtom, {
      monitoring_comment_write: canWrite
    } as UserPermissions);
    store.set(aclAtom, {
      actions: {
        host: { comment: canCommentHosts },
        service: { comment: canCommentServices }
      }
    } as Acl);
  };

  if (!permissionsArriveLater) {
    grantPermissions();
  }

  if (selectedColumns) {
    store.set(selectedColumnIdsAtom, selectedColumns);
  }
  if (storedFilters) {
    store.set(filtersAtom, { ...defaultFilters, ...storedFilters });
  }
  if (timezone) {
    store.set(userAtom, { ...store.get(userAtom), timezone });
  }

  interceptAPIRequest({
    alias: 'getComments',
    method: Method.GET,
    path: `**${commentsEndpoint}?**`,
    response: listFails
      ? { code: 500, message: 'Internal error' }
      : isEmpty
        ? emptyCommentsResponse
        : commentTexts
          ? toCommentsResponse(commentTexts)
          : commentsResponse,
    statusCode: listFails ? 500 : 200
  });

  if (addFailsWith === 401 || addFailsWith === 503) {
    interceptRequest(
      Method.POST,
      `**${commentsEndpoint}`,
      () => new HttpResponse(null, { status: addFailsWith }),
      'addComments'
    );
  } else {
    interceptAPIRequest({
      alias: 'addComments',
      delay: addDelay,
      method: Method.POST,
      path: `**${commentsEndpoint}`,
      response: addFailsWith
        ? { code: addFailsWith, message: addRefusedMessage }
        : undefined,
      statusCode: addFailsWith ?? 202
    });
  }

  interceptAPIRequest({
    alias: 'getHostChoices',
    method: Method.GET,
    path: `**${commentHostsEndpoint}?**`,
    response: hostChoicesResponse
  });

  // The host selector looked up by exact id, as deep links do: host 10 is
  // known, host 99 is not (or is out of the user's sight).
  interceptAPIRequest({
    alias: 'resolveHost',
    method: Method.GET,
    path: `**${commentHostsEndpoint}?**`,
    query: { name: 'id', value: '10' },
    response: resolvedHostResponse
  });
  interceptAPIRequest({
    alias: 'resolveUnknownHost',
    method: Method.GET,
    path: `**${commentHostsEndpoint}?**`,
    query: { name: 'id', value: '99' },
    response: emptyCommentsResponse
  });

  interceptAPIRequest({
    alias: 'getServiceChoices',
    method: Method.GET,
    path: `**${commentServicesEndpoint}?**`,
    response: serviceChoicesResponse
  });

  [1, 2, 3].forEach((id) => {
    const statusCode = deleteFails.includes(id)
      ? 503
      : deleteForbidden.includes(id)
        ? 403
        : deleteGone.includes(id)
          ? 404
          : 202;

    interceptAPIRequest({
      alias: `deleteComment${id}`,
      method: Method.DELETE,
      path: `**${getCommentEndpoint({ id })}`,
      response:
        statusCode === 503
          ? { code: 0, message: deleteRefusedMessage }
          : statusCode === 403
            ? { code: 403, message: deleteForbiddenMessage }
            : statusCode === 404
              ? { code: 404, message: 'Comment not found.' }
              : undefined,
      statusCode
    });
  });

  // A client of its own, so no cache leaks from one test to the next.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  router?.dispose();
  router = createBrowserRouter([
    { element: <PageRoutes pageWidth={pageWidth} />, path: '*' }
  ]);

  const renderResult = render(
    <SnackbarProvider>
      <QueryClientProvider client={queryClient}>
        <Provider store={store}>
          <RouterProvider router={router} />
        </Provider>
      </QueryClientProvider>
    </SnackbarProvider>
  );

  return { ...renderResult, grantPermissions, store };
};

export default initialize;
