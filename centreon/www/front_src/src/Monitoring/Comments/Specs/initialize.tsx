import { SnackbarProvider } from '@centreon/ui';
import {
  type Acl,
  aclAtom,
  type UserPermissions,
  userAtom,
  userPermissionsAtom
} from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptAPIRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import type { RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter as Router } from 'react-router';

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
  serviceChoicesResponse
} from './utils';

interface Props {
  // The add refused with this status, answered with `addRefusedMessage`.
  addFailsWith?: 403 | 422;
  canCommentHosts?: boolean;
  canCommentServices?: boolean;
  // The page in read and write mode.
  canWrite?: boolean;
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
  // The query string the page opens on.
  search?: string;
  // The columns chosen, in the order they were chosen.
  selectedColumns?: Array<string>;
}

export const deleteRefusedMessage =
  'The commands could not be handed to the engines.';
export const deleteForbiddenMessage =
  'You are not allowed to delete this comment.';
export const addRefusedMessage =
  'One or more resources do not exist or are not accessible.';

const initialize = ({
  addFailsWith,
  canCommentHosts = true,
  canCommentServices = true,
  canWrite = true,
  deleteFails = [],
  deleteForbidden = [],
  deleteGone = [],
  permissionsArriveLater = false,
  storedFilters,
  isEmpty = false,
  listFails = false,
  search = '',
  selectedColumns,
  timezone
}: Props = {}): RenderResult & { grantPermissions: () => void } => {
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
        : commentsResponse,
    statusCode: listFails ? 500 : 200
  });

  interceptAPIRequest({
    alias: 'addComments',
    method: Method.POST,
    path: `**${commentsEndpoint}`,
    response: addFailsWith
      ? { code: addFailsWith, message: addRefusedMessage }
      : undefined,
    statusCode: addFailsWith ?? 202
  });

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

  const renderResult = render(
    <Router>
      <SnackbarProvider>
        <QueryClientProvider client={queryClient}>
          <Provider store={store}>
            <div style={{ height: '100vh' }}>
              <Comments />
            </div>
          </Provider>
        </QueryClientProvider>
      </SnackbarProvider>
    </Router>
  );

  return { ...renderResult, grantPermissions };
};

export default initialize;
