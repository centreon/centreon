import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelConnectedUsersLoadFailed,
  labelNoConnectedUser,
  labelNoReloadPending,
  labelReloadFailed,
  labelReloadForEveryone,
  labelReloadForSelection,
  labelReloadPending,
  labelReloadRequested,
  labelRetry
} from '../translatedLabels';
import initialize, { interceptUsers } from './initialize';

const getRow = async (name: string): Promise<HTMLElement> => {
  const row = (await screen.findByText(name)).closest('[role="row"]');

  return row as HTMLElement;
};

const getButton = (name: string): Promise<HTMLElement> =>
  screen.findByRole('button', { name });

describe('Reload access rules: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('lists the connected users with their sessions and status', async () => {
    initialize();

    const { request } = await waitForRequest('@getUsers');
    const alice = within(await getRow("alice d'arc"));

    expect(request.url.pathname).toContain(
      '/api/administration/access_rules_reload/users'
    );
    expect(alice.getByText('2')).toBeVisible();
    expect(alice.getByText(/March 2, 2026/)).toBeVisible();
    expect(within(await getRow('bob')).queryByText(/19(69|70)/)).toBeNull();
    expect(alice.getByText(labelNoReloadPending)).toBeVisible();
    expect(
      within(await getRow('bob')).getByText(labelReloadPending)
    ).toBeVisible();
  });

  it('tells there is nobody to reload for', async () => {
    initialize({ isEmpty: true });

    expect(await screen.findByText(labelNoConnectedUser)).toBeVisible();
  });

  it('reloads for everyone without a selection', async () => {
    initialize();
    await getRow("alice d'arc");

    await userEvent.click(await getButton(labelReloadForEveryone));

    const { request } = await waitForRequest('@reload');

    expect(request.url.pathname).toContain(
      '/api/administration/access_rules_reload'
    );
    expect(request.body).toEqual({ user_ids: null });
    expect(await screen.findByText(labelReloadRequested)).toBeVisible();
  });

  it('reloads for the selected users, then clears the selection', async () => {
    initialize();

    await userEvent.click(within(await getRow('bob')).getByRole('checkbox'));
    await userEvent.click(await getButton(labelReloadForSelection));

    const { request } = await waitForRequest('@reload');

    expect(request.body).toEqual({ user_ids: [12] });
    expect(await getButton(labelReloadForEveryone)).toBeVisible();
  });

  it('reloads for one user from their row', async () => {
    initialize();
    await getRow("alice d'arc");

    await userEvent.click(await getButton("Reload for alice d'arc"));

    const { request } = await waitForRequest('@reload');

    expect(request.body).toEqual({ user_ids: [11] });
  });

  it('reads the status again once the reload is accepted', async () => {
    initialize();
    const alice = within(await getRow("alice d'arc"));

    expect(alice.getByText(labelNoReloadPending)).toBeVisible();

    interceptUsers({ isEveryonePending: true });
    await userEvent.click(await getButton(labelReloadForEveryone));

    expect(await alice.findByText(labelReloadPending)).toBeVisible();
  });

  it('keeps the selection when the API refuses the reload', async () => {
    initialize({ isReloadRefused: true });

    await userEvent.click(within(await getRow('bob')).getByRole('checkbox'));
    await userEvent.click(await getButton(labelReloadForSelection));
    await waitForRequest('@reload');

    expect(await screen.findByText('Refused')).toBeVisible();
    expect(screen.queryByText(labelReloadRequested)).toBeNull();
    expect(await getButton(labelReloadForSelection)).toBeVisible();
  });

  it.each(['empty', 'html'] as const)(
    'tells a failure the API does not explain: %s',
    async (unreadableReload) => {
      initialize({ unreadableReload });

      await userEvent.click(within(await getRow('bob')).getByRole('checkbox'));
      await userEvent.click(await getButton(labelReloadForSelection));

      expect(await screen.findByText(labelReloadFailed)).toBeVisible();
      expect(screen.queryByText(labelReloadRequested)).toBeNull();
      expect(await getButton(labelReloadForSelection)).toBeVisible();
    }
  );

  it('forgets a selected user who logged out', async () => {
    initialize();
    await userEvent.click(within(await getRow('bob')).getByRole('checkbox'));

    interceptUsers({ userIds: [11] });
    await userEvent.click(await getButton("Reload for alice d'arc"));

    expect(await getButton(labelReloadForEveryone)).toBeVisible();
    expect(screen.queryByText('bob')).toBeNull();

    interceptUsers();
    await userEvent.click(await getButton("Reload for alice d'arc"));

    expect(within(await getRow('bob')).getByRole('checkbox')).not.toBeChecked();
  });

  it('only shows the list without write access', async () => {
    initialize({ hasWriteAccess: false });
    await getRow("alice d'arc");

    expect(screen.queryAllByRole('checkbox')).toHaveLength(0);
    expect(screen.queryByText(labelReloadForEveryone)).toBeNull();
    expect(
      screen.queryByRole('button', { name: "Reload for alice d'arc" })
    ).toBeNull();
  });

  it('offers to retry when the users could not be loaded', async () => {
    initialize({ hasFailed: true });

    expect(
      await screen.findByText(labelConnectedUsersLoadFailed)
    ).toBeVisible();

    interceptUsers();
    await userEvent.click(await getButton(labelRetry));

    expect(await getRow("alice d'arc")).toBeVisible();
  });
});
