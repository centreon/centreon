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
import Curves from '..';
import {
  curveServicesEndpoint,
  curvesEndpoint,
  duplicateCurvesEndpoint,
  getCurveEndpoint,
  metricNamesEndpoint
} from '../api/endpoints';
import { columnsAtomKey, filtersAtomKey } from '../utils';
import {
  curves,
  curvesResponse,
  emptyCurvesResponse,
  metricNamesResponse,
  servicesResponse
} from './utils';

interface Props {
  // The create refused with this status and `refusedMessage`.
  createFailsWith?: 409 | 422;
  // The curves whose delete the API refuses: the default one, as it does.
  deleteRefused?: Array<number>;
  // What the duplication answers: one copy made by default.
  duplicateMembers?: Array<{ source_id?: number; status: number }>;
  // Read and write access to the page.
  hasWriteAccess?: boolean;
  isAdmin?: boolean;
  isEmpty?: boolean;
  listFails?: boolean;
  // The edit refused with this status and `refusedMessage`.
  patchFailsWith?: 409 | 500;
  // What a refused create or edit answers, `refusedMessage` by default.
  refusal?: string;
}

export const refusedMessage = 'A curve named Traffic in already exists here';
export const deleteRefusedMessage = 'The default curve cannot be deleted';

const initialize = ({
  createFailsWith,
  deleteRefused = [1],
  duplicateMembers = [{ status: 204 }],
  hasWriteAccess = true,
  isAdmin = false,
  isEmpty = false,
  listFails = false,
  patchFailsWith,
  refusal = refusedMessage
}: Props = {}): RenderResult => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  // The form is URL-driven, the listing state survives in the storage, and
  // the page is not reloaded between tests.
  window.history.pushState({}, '', window.location.pathname);
  localStorage.removeItem(filtersAtomKey);
  localStorage.removeItem(columnsAtomKey);

  const store = createStore();

  store.set(userPermissionsAtom, {
    monitoring_performance_curve_write: hasWriteAccess
  } as UserPermissions);
  store.set(userAtom, { ...store.get(userAtom), isAdmin });
  store.set(defaultLimitPerPageAtom, 10);

  interceptAPIRequest({
    alias: 'getCurves',
    method: Method.GET,
    path: `**${curvesEndpoint}?**`,
    response: listFails
      ? { code: 500, message: 'Internal error' }
      : isEmpty
        ? emptyCurvesResponse
        : curvesResponse,
    statusCode: listFails ? 500 : 200
  });

  curves.forEach((curve) => {
    interceptAPIRequest({
      alias: `getCurve${curve.id}`,
      method: Method.GET,
      path: `**${getCurveEndpoint({ id: curve.id })}`,
      response: curve
    });

    // Recorded whatever the body, as every edit is a partial update.
    interceptRequest(
      Method.PATCH,
      `**${getCurveEndpoint({ id: curve.id })}`,
      () =>
        patchFailsWith
          ? HttpResponse.json(
              { code: patchFailsWith, message: refusal },
              { status: patchFailsWith }
            )
          : HttpResponse.json(curve),
      `patchCurve${curve.id}`
    );

    const isRefused = deleteRefused.includes(curve.id);

    interceptRequest(
      Method.DELETE,
      `**${getCurveEndpoint({ id: curve.id })}`,
      () =>
        isRefused
          ? HttpResponse.json(
              { code: 409, message: deleteRefusedMessage },
              { status: 409 }
            )
          : new HttpResponse(null, { status: 204 }),
      `deleteCurve${curve.id}`
    );
  });

  interceptAPIRequest({
    alias: 'createCurve',
    method: Method.POST,
    path: `**${curvesEndpoint}`,
    response: createFailsWith
      ? { code: createFailsWith, message: refusal }
      : { ...curves[1], id: 4 },
    statusCode: createFailsWith ?? 201
  });

  interceptAPIRequest({
    alias: 'duplicateCurves',
    method: Method.POST,
    path: `**${duplicateCurvesEndpoint}`,
    response: {
      '@type': 'Collection',
      member: duplicateMembers,
      totalItems: duplicateMembers.length
    }
  });

  interceptAPIRequest({
    alias: 'getMetricNames',
    method: Method.GET,
    path: `**${metricNamesEndpoint}?**`,
    response: metricNamesResponse
  });

  interceptAPIRequest({
    alias: 'getServices',
    method: Method.GET,
    path: `**${curveServicesEndpoint}?**`,
    response: servicesResponse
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
              <Curves />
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

  await waitForRequest('@getCurves');
  await screen.findByText('Traffic in');
};

export const getPanel = (): Promise<HTMLElement> =>
  screen.findByTestId(panelDataTestIds.content);

export const openRow = async (name: string, id: number): Promise<void> => {
  await userEvent.click(await screen.findByText(name));
  await waitForRequest(`@getCurve${id}`);
};

export const openCreationForm = async (): Promise<HTMLElement> => {
  await userEvent.click(await screen.findByTestId('add-resource'));

  return getPanel();
};

export const getSaveButton = (): Promise<HTMLElement> =>
  screen.findByTestId(panelDataTestIds.save);
