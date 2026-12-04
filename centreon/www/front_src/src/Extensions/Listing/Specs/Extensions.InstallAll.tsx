import { platformVersionsAtom } from '@centreon/ui-context';

import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import navigationAtom from '../../../Navigation/navigationAtoms';
import { labelInstallAll, labelInstallSucceeded } from '../../translatedLabels';
import initialize, { actionsInFlight, sentActions } from './initialize';
import { getListResponse, outdatedModuleIds } from './utils';

const [bam, map] = outdatedModuleIds;

type Store = ReturnType<typeof initialize>['store'];

const renderUninstalledModules = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<{ button: HTMLElement; store: Store; unmount: () => void }> => {
  const { store, unmount } = initialize({
    isUninstalled: true,
    updateDelay: 300,
    ...props
  });
  await waitForRequest('@getExtensions');
  const button = await screen.findByRole('button', { name: labelInstallAll });
  await waitFor(() => expect(button).toBeEnabled());

  return { button, store, unmount };
};

// The reloads are awaited: pending at unmount, they would be cancelled.
const waitForReloads = async (store: Store): Promise<void> => {
  await waitFor(
    () => {
      expect(store.get(navigationAtom)).not.toBeNull();
      expect(store.get(platformVersionsAtom)).not.toBeNull();
    },
    { timeout: 3000 }
  );
  expect(screen.queryAllByRole('progressbar')).toHaveLength(0);
};

const installedAll = ['list', `install:${bam}`, `install:${map}`, 'list'];

const [{ version }] = getListResponse(false).result.module.entities;

const findInstallButtons = (): Promise<Array<HTMLElement>> =>
  screen.findAllByRole('button', { name: version.available });

export default () => {
  describe('Install all: ', () => {
    it('installs the modules one at a time, then refreshes the list', async () => {
      const { button, store } = await renderUninstalledModules();

      await userEvent.click(button);
      await waitForReloads(store);

      expect(sentActions).toEqual(installedAll);
      expect(actionsInFlight.max).toBe(1);
    });

    it('shows every module as installing and disables the button, so a second click sends nothing', async () => {
      const { button, store } = await renderUninstalledModules();

      await userEvent.dblClick(button);

      await waitFor(() => expect(button).toBeDisabled());
      expect(screen.getAllByRole('progressbar')).toHaveLength(2);

      await waitForReloads(store);
      expect(button).toBeEnabled();
      expect(getRequestCalls('@postExtensionAction')).toHaveLength(2);
      expect(sentActions).toEqual(installedAll);
    });

    it('carries on after a failed install and resets the spinners', async () => {
      const { button, store } = await renderUninstalledModules({
        failingUpdateId: bam
      });

      await userEvent.click(button);
      await waitForReloads(store);

      expect(sentActions).toEqual(installedAll);
      expect(button).toBeEnabled();
      expect(await screen.findByText(`${bam}: Update failed`)).toBeVisible();
      expect(screen.getAllByText(labelInstallSucceeded)).toHaveLength(1);
    });

    it('resets the spinners when the list refresh fails', async () => {
      const { button, store } = await renderUninstalledModules({
        isRefreshFailing: true
      });

      await userEvent.click(button);
      await waitForReloads(store);

      expect(button).toBeEnabled();
    });

    it('sends the remaining installs once the page is left', async () => {
      const { button, unmount } = await renderUninstalledModules();

      await userEvent.click(button);
      await waitFor(() => expect(sentActions).toContain(`install:${bam}`));
      unmount();

      await waitFor(() =>
        expect(sentActions).toEqual([
          'list',
          `install:${bam}`,
          `install:${map}`
        ])
      );
    });
  });

  describe('Install one: ', () => {
    const installFirstModule = async (
      props: Parameters<typeof initialize>[0]
    ): Promise<HTMLElement> => {
      const { button, store } = await renderUninstalledModules(props);

      const [installButton] = await findInstallButtons();
      await userEvent.click(installButton);
      await waitForReloads(store);

      return button;
    };

    it('disables "Install all" until the install ends', async () => {
      const { button, store } = await renderUninstalledModules();

      const [installButton] = await findInstallButtons();
      await userEvent.click(installButton);

      await waitFor(() => expect(button).toBeDisabled());
      await waitForReloads(store);
      expect(button).toBeEnabled();
    });

    it('resets the spinner and enables "Install all" after a failed install', async () => {
      const button = await installFirstModule({ failingUpdateId: bam });

      expect(sentActions).toEqual(['list', `install:${bam}`, 'list']);
      expect(button).toBeEnabled();
      expect(await screen.findByText('Update failed')).toBeVisible();
    });

    it('resets the spinner and enables "Install all" when the list refresh fails', async () => {
      const button = await installFirstModule({ isRefreshFailing: true });

      expect(sentActions).toEqual(['list', `install:${bam}`, 'list']);
      expect(button).toBeEnabled();
    });
  });
};
