import { SnackbarProvider, TestQueryProvider } from '@centreon/ui';

import { interceptAPIRequest, Method, waitForRequest } from '@test-setup/api';
import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Formik } from 'formik';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';

import Actions from '../../../Listing/Actions/Actions';
import { notificationEndpoint } from '../../../Panel/api/endpoints';
import PanelDuplicate from '../../../Panel/Header/Actions/Duplicate';
import { getNotificationResponse } from '../../../Panel/specs/testUtils';
import {
  labelDiscard,
  labelDuplicate,
  labelFailedToDuplicateNotification,
  labelNotificationName,
  labelRequired
} from '../../../translatedLabels';
import { DuplicationForm } from '..';

const panelRule = {
  contactgroups: [],
  hostGroups: { events: [], ids: [], type: 'hostgroup' },
  id: 1,
  isActivated: true,
  messages: { channel: { label: 'Email' }, message: '', subject: 'Subject' },
  name: 'Rule 1',
  serviceGroups: { events: [], ids: [], type: 'servicegroup' },
  timeperiod: { id: 1 },
  users: []
};

const mockRule = ({
  id,
  delay,
  statusCode = 200
}: {
  id: number;
  delay?: number;
  statusCode?: number;
}): void => {
  interceptAPIRequest({
    alias: `rule${id}`,
    delay,
    method: Method.GET,
    path: notificationEndpoint({ id }),
    response:
      statusCode === 200
        ? { ...getNotificationResponse({}), id }
        : { message: 'Rule unavailable' },
    statusCode
  });
};

const renderRowActions = (id: number): JSX.Element => (
  <Actions isHovered={false} isSelected={false} row={{ id }} />
);

const initialize = (): void => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  interceptAPIRequest({
    alias: 'duplicate',
    method: Method.POST,
    path: notificationEndpoint({}),
    response: {}
  });

  render(
    <Provider store={createStore()}>
      <TestQueryProvider>
        <SnackbarProvider maxSnackbars={10}>
          <div>
            {renderRowActions(1)}
            {renderRowActions(2)}
            <Formik initialValues={panelRule} onSubmit={() => undefined}>
              <PanelDuplicate />
            </Formik>
            <DuplicationForm />
          </div>
        </SnackbarProvider>
      </TestQueryProvider>
    </Provider>
  );
};

// The two rows come first, the panel's button last.
const openDialog = async (button: number): Promise<void> => {
  await userEvent.click(
    screen.getAllByRole('button', { name: labelDuplicate })[button]
  );
  await userEvent.clear(await screen.findByLabelText(labelNotificationName));
  await userEvent.type(
    screen.getByLabelText(labelNotificationName),
    'Copy of the rule'
  );
};

const closeDialog = async (): Promise<void> => {
  await userEvent.click(screen.getByRole('button', { name: labelDiscard }));
  await waitFor(() => {
    expect(screen.queryByLabelText(labelNotificationName)).toBeNull();
  });
};

const getConfirmButton = (): HTMLElement =>
  screen.getByTestId('Confirm') as HTMLElement;

// Longer than the delay the rules are mocked with.
const waitForConfirmToBeEnabled = (): Promise<void> =>
  waitFor(() => expect(getConfirmButton()).toBeEnabled(), { timeout: 5000 });

describe('Duplicate a notification rule', () => {
  beforeEach(() => {
    expect.hasAssertions();
    initialize();
  });

  it('cannot be confirmed before the rule is loaded', async () => {
    mockRule({ delay: 1500, id: 1 });

    await openDialog(0);

    expect(getConfirmButton()).toBeDisabled();

    await waitForConfirmToBeEnabled();
    await userEvent.click(getConfirmButton());

    const { request } = await waitForRequest('@duplicate');

    expect(request.body).toMatchObject({
      name: 'Copy of the rule',
      timeperiod_id: expect.any(Number)
    });
  });

  it('cannot be confirmed with the rule loaded for a previous duplication', async () => {
    mockRule({ id: 1 });
    mockRule({ delay: 1500, id: 2 });

    await openDialog(0);
    await waitForConfirmToBeEnabled();
    await closeDialog();

    await openDialog(1);

    expect(getConfirmButton()).toBeDisabled();
    await waitForConfirmToBeEnabled();
  });

  it.each([
    ['loads again', { delay: 1500 }],
    ['fails to load again', { statusCode: 500 }]
  ])(
    'cannot be confirmed with the previous version of a rule which %s',
    async (_, reload) => {
      mockRule({ id: 1 });

      await openDialog(0);
      await waitForConfirmToBeEnabled();
      await closeDialog();
      await waitForRequest('@rule1');

      mockRule({ id: 1, ...reload });
      await openDialog(0);

      expect(getConfirmButton()).toBeDisabled();
      await waitForRequest('@rule1');
    }
  );

  it('cannot be confirmed when the rule fails to load, and asks for it again', async () => {
    mockRule({ id: 1, statusCode: 500 });

    await openDialog(0);

    // Told once, whatever the number of rows
    expect(await screen.findAllByText('Rule unavailable')).toHaveLength(1);
    expect(getConfirmButton()).toBeDisabled();

    await closeDialog();
    await waitForRequest('@rule1');
    await openDialog(0);

    await waitForRequest('@rule1');
    expect(getConfirmButton()).toBeDisabled();
  });

  it('asks for a new name once the previous one is discarded', async () => {
    mockRule({ id: 1 });
    mockRule({ id: 2 });

    await openDialog(0);
    await closeDialog();
    await userEvent.click(
      screen.getAllByRole('button', { name: labelDuplicate })[1]
    );

    expect(await screen.findByLabelText(labelNotificationName)).toHaveValue('');
    expect(screen.queryByText(labelRequired)).toBeNull();
  });

  it('asks for a new name once a duplication failed', async () => {
    mockRule({ id: 1 });
    mockRule({ id: 2 });
    interceptAPIRequest({
      alias: 'duplicate',
      method: Method.POST,
      path: notificationEndpoint({}),
      response: { message: 'Not duplicated' },
      statusCode: 500
    });

    await openDialog(0);
    await waitForConfirmToBeEnabled();
    await userEvent.click(getConfirmButton());
    await screen.findByText('Not duplicated');
    await waitFor(() => {
      expect(screen.queryByLabelText(labelNotificationName)).toBeNull();
    });
    await userEvent.click(
      screen.getAllByRole('button', { name: labelDuplicate })[1]
    );

    expect(await screen.findByLabelText(labelNotificationName)).toHaveValue('');
  });

  it('cannot be discarded while the rule is duplicated', async () => {
    mockRule({ id: 1 });
    interceptAPIRequest({
      alias: 'duplicate',
      delay: 1500,
      method: Method.POST,
      path: notificationEndpoint({}),
      response: {}
    });

    await openDialog(0);
    await waitForConfirmToBeEnabled();
    await userEvent.click(getConfirmButton());

    await waitFor(() => {
      expect(screen.getByRole('button', { name: labelDiscard })).toBeDisabled();
    });
  });

  it('closes, and tells it failed, for a rule without any message', async () => {
    interceptAPIRequest({
      alias: 'rule1',
      method: Method.GET,
      path: notificationEndpoint({ id: 1 }),
      response: { ...getNotificationResponse({}), id: 1, messages: [] }
    });

    await openDialog(0);
    await waitForConfirmToBeEnabled();
    await userEvent.click(getConfirmButton());

    expect(
      await screen.findByText(labelFailedToDuplicateNotification)
    ).toBeVisible();
    await waitFor(() => {
      expect(screen.queryByLabelText(labelNotificationName)).toBeNull();
    });
  });

  it('can be confirmed at once from the panel, with its values', async () => {
    mockRule({ delay: 10_000, id: 1 });

    await openDialog(2);

    expect(getConfirmButton()).toBeEnabled();
    await userEvent.click(getConfirmButton());

    const { request } = await waitForRequest('@duplicate');

    expect(request.body).toMatchObject({
      name: 'Copy of the rule',
      timeperiod_id: 1
    });
  });
});
