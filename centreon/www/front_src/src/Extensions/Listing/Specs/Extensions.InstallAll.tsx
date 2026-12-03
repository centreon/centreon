import { platformVersionsAtom } from '@centreon/ui-context';

import { waitForRequest } from '@test-setup/api';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import navigationAtom from '../../../Navigation/navigationAtoms';
import { labelInstallAll } from '../../translatedLabels';
import initialize, { actionsInFlight, sentActions } from './initialize';
import { outdatedModuleIds } from './utils';

const [bam, map] = outdatedModuleIds;

const renderUninstalledModules = async (): Promise<{
  button: HTMLElement;
  unmount: () => void;
  store: ReturnType<typeof initialize>['store'];
}> => {
  const { store, unmount } = initialize({
    isUninstalled: true,
    updateDelay: 300
  });
  await waitForRequest('@getExtensions');
  const button = await screen.findByRole('button', { name: labelInstallAll });
  await waitFor(() => expect(button).toBeEnabled());

  return { button, store, unmount };
};

export default () => {
  describe('Install all: ', () => {
    it('installs the modules one at a time, then refreshes the list', async () => {
      const { button, store } = await renderUninstalledModules();

      await userEvent.click(button);

      // The reloads are awaited: pending at unmount, they would be cancelled.
      await waitFor(() => {
        expect(store.get(navigationAtom)).not.toBeNull();
        expect(store.get(platformVersionsAtom)).not.toBeNull();
      });
      expect(sentActions).toEqual([
        'list',
        `install:${bam}`,
        `install:${map}`,
        'list'
      ]);
      expect(actionsInFlight.max).toBe(1);
      expect(screen.queryAllByRole('progressbar')).toHaveLength(0);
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
};
