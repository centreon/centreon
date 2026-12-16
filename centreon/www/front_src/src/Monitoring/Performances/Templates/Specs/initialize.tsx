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

import { panelDataTestIds } from '../../../../Configuration/ConfigurationBase/Panel/dataTestIds';
import Templates from '..';
import {
  duplicateGraphTemplatesEndpoint,
  getGraphTemplateEndpoint,
  graphTemplatesEndpoint
} from '../api/endpoints';
import { columnsAtomKey, filtersAtomKey } from '../utils';
import { emptyTemplatesResponse, templates, templatesResponse } from './utils';

interface Props {
  // The create refused with this status and `refusedMessage`.
  createFailsWith?: 409 | 422;
  // The templates whose delete the API refuses: the default one, as it does.
  deleteRefused?: Array<number>;
  // What the duplication answers: one copy made by default.
  duplicateMembers?: Array<{ source_id?: number; status: number }>;
  // Read and write access to the page.
  hasWriteAccess?: boolean;
  isAdmin?: boolean;
  isEmpty?: boolean;
  listFails?: boolean;
}

export const refusedMessage = 'A graph template named Storage already exists';
export const deleteRefusedMessage =
  'The default graph template cannot be deleted';

const initialize = ({
  createFailsWith,
  deleteRefused = [1],
  duplicateMembers = [{ status: 204 }],
  hasWriteAccess = true,
  isAdmin = false,
  isEmpty = false,
  listFails = false
}: Props = {}): RenderResult => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  // The form is URL-driven, the listing state survives in the storage, and
  // the page is not reloaded between tests.
  window.history.pushState({}, '', window.location.pathname);
  localStorage.removeItem(filtersAtomKey);
  localStorage.removeItem(columnsAtomKey);

  const store = createStore();

  store.set(userPermissionsAtom, {
    monitoring_performance_graph_template_write: hasWriteAccess
  } as UserPermissions);
  store.set(userAtom, { ...store.get(userAtom), isAdmin });
  store.set(defaultLimitPerPageAtom, 10);

  interceptAPIRequest({
    alias: 'getTemplates',
    method: Method.GET,
    path: `**${graphTemplatesEndpoint}?**`,
    response: listFails
      ? { code: 500, message: 'Internal error' }
      : isEmpty
        ? emptyTemplatesResponse
        : templatesResponse,
    statusCode: listFails ? 500 : 200
  });

  templates.forEach((template) => {
    interceptAPIRequest({
      alias: `getTemplate${template.id}`,
      method: Method.GET,
      path: `**${getGraphTemplateEndpoint({ id: template.id })}`,
      response: template
    });

    // Recorded whatever the body, as every edit is a partial update.
    interceptRequest(
      Method.PATCH,
      `**${getGraphTemplateEndpoint({ id: template.id })}`,
      () => HttpResponse.json(template),
      `patchTemplate${template.id}`
    );

    const isRefused = deleteRefused.includes(template.id);

    interceptRequest(
      Method.DELETE,
      `**${getGraphTemplateEndpoint({ id: template.id })}`,
      () =>
        isRefused
          ? HttpResponse.json(
              { code: 409, message: deleteRefusedMessage },
              { status: 409 }
            )
          : new HttpResponse(null, { status: 204 }),
      `deleteTemplate${template.id}`
    );
  });

  interceptAPIRequest({
    alias: 'createTemplate',
    method: Method.POST,
    path: `**${graphTemplatesEndpoint}`,
    response: createFailsWith
      ? { code: createFailsWith, message: refusedMessage }
      : { ...templates[1], id: 4 },
    statusCode: createFailsWith ?? 201
  });

  interceptAPIRequest({
    alias: 'duplicateTemplates',
    method: Method.POST,
    path: `**${duplicateGraphTemplatesEndpoint}`,
    response: {
      '@type': 'Collection',
      member: duplicateMembers,
      totalItems: duplicateMembers.length
    }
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
            <div style={{ height: '100vh' }}>
              <Templates />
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

  await waitForRequest('@getTemplates');
  await screen.findByText('Storage');
};

export const getPanel = (): Promise<HTMLElement> =>
  screen.findByTestId(panelDataTestIds.content);

export const openRow = async (name: string, id: number): Promise<void> => {
  await userEvent.click(await screen.findByText(name));
  await waitForRequest(`@getTemplate${id}`);
};

export const openCreationForm = async (): Promise<HTMLElement> => {
  await userEvent.click(await screen.findByTestId('add-resource'));

  return getPanel();
};

export const getSaveButton = (): Promise<HTMLElement> =>
  screen.findByTestId(panelDataTestIds.save);
