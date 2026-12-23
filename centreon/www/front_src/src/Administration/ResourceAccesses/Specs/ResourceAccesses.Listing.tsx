import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelFilters,
  labelSearch
} from '../../../Configuration/ConfigurationBase/translatedLabels';
import {
  labelResourceAccess,
  labelResourceAccessDescription,
  labelRules,
  labelStatus,
  labelWelcomeToResourceAccess
} from '../translatedLabels';
import initialize, { initializeListing } from './initialize';

export default () => {
  describe('Listing: ', () => {
    it('lists the resource accesses with their rules, sorted by name', async () => {
      initialize();

      const { request } = await waitForRequest('@getResourceAccesses');

      expect(request.url.pathname).toContain(
        '/api/administration/resource_accesses'
      );
      expect(request.url.pathname).not.toContain('/api/latest');
      expect(request.url.searchParams.get('sort[name]')).toBe('asc');

      expect(await screen.findByText(labelResourceAccess)).toBeVisible();
      expect(screen.getByText(labelResourceAccessDescription)).toBeVisible();
      expect(await screen.findByText(labelRules)).toBeVisible();

      const row = (await screen.findByText('Operators')).closest(
        '.MuiTableRow-root'
      ) as HTMLElement;

      expect(within(row).getByText('Operators description')).toBeVisible();
      expect(within(row).getByText('2')).toBeVisible();
      expect(
        within(row).getByText('All hosts, All image folders')
      ).toBeVisible();
    });

    it('searches the name or the description', async () => {
      await initializeListing();

      await userEvent.type(screen.getByPlaceholderText(labelSearch), 'ops');

      const { request } = await waitForRequest('@getResourceAccesses');

      expect(request.url.searchParams.get('search')).toBe('ops');
    });

    it('filters on the status', async () => {
      await initializeListing();

      await userEvent.click(screen.getByTestId(labelFilters));

      const panel = await screen.findByTestId('advanced-filters');
      const status = within(panel).getAllByText(labelStatus)[0];

      await userEvent.click(
        status.parentElement?.querySelector('input') as HTMLInputElement
      );
      await userEvent.click(screen.getByTestId(labelSearch));

      const { request } = await waitForRequest('@getResourceAccesses');

      expect(request.url.searchParams.get('activated')).toBe('true');
    });

    it('welcomes when there is no resource access', async () => {
      initialize({ isEmpty: true });

      expect(
        await screen.findByText(labelWelcomeToResourceAccess)
      ).toBeVisible();
    });
  });
};
