import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { labelSearch } from '../../../Configuration/ConfigurationBase/translatedLabels';
import {
  labelActionAccess,
  labelActionAccessDescription,
  labelRules,
  labelWelcomeToActionAccess
} from '../translatedLabels';
import initialize, { initializeListing } from './initialize';

export default () => {
  describe('Listing: ', () => {
    it('lists the action accesses with their rules, sorted by name', async () => {
      initialize();

      const { request } = await waitForRequest('@getActionAccesses');

      expect(request.url.pathname).toContain(
        '/api/administration/action_accesses'
      );
      expect(request.url.pathname).not.toContain('/api/latest');
      expect(request.url.searchParams.get('sort[name]')).toBe('asc');

      expect(await screen.findByText(labelActionAccess)).toBeVisible();
      expect(screen.getByText(labelActionAccessDescription)).toBeVisible();
      expect(await screen.findByText(labelRules)).toBeVisible();

      const row = (await screen.findByText('Operators')).closest(
        '.MuiTableRow-root'
      ) as HTMLElement;

      expect(within(row).getByText('Operators description')).toBeVisible();
      expect(within(row).getByText('2')).toBeVisible();
    });

    it('searches the name or the description', async () => {
      await initializeListing();

      await userEvent.type(screen.getByPlaceholderText(labelSearch), 'ops');

      const { request } = await waitForRequest('@getActionAccesses');

      expect(request.url.searchParams.get('search')).toBe('ops');
    });

    it('welcomes when there is no action access', async () => {
      initialize({ isEmpty: true });

      expect(await screen.findByText(labelWelcomeToActionAccess)).toBeVisible();
    });
  });
};
