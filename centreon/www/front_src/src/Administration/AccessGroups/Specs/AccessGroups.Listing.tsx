import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { listingDataTestIds } from '../../../Configuration/ConfigurationBase/Listing/dataTestIds';
import {
  labelActions,
  labelEnableDisable,
  labelFilters,
  labelSearch
} from '../../../Configuration/ConfigurationBase/translatedLabels';
import {
  labelAccessRules,
  labelAccessRulesDescription,
  labelContactGroups,
  labelContacts,
  labelMenuAccesses,
  labelStatus,
  labelWelcomeToAccessRules
} from '../translatedLabels';
import initialize, { initializeListing } from './initialize';

export default () => {
  describe('Listing: ', () => {
    it('lists the groups with their members, sorted by name', async () => {
      initialize();

      const { request } = await waitForRequest('@getAccessGroups');

      expect(request.url.pathname).toContain(
        '/api/administration/access_groups'
      );
      expect(request.url.pathname).not.toContain('/api/latest');
      expect(request.url.searchParams.get('sort[name]')).toBe('asc');

      expect(await screen.findByText(labelAccessRules)).toBeVisible();
      expect(screen.getByText(labelAccessRulesDescription)).toBeVisible();

      const row = (await screen.findByText('Operators')).closest(
        '[role="row"], .MuiTableRow-root'
      ) as HTMLElement;

      expect(within(row).getByText('Operators alias')).toBeVisible();
      expect(within(row).getByText('2')).toBeVisible();
      expect(within(row).getByText('1')).toBeVisible();

      expect(screen.getByText(labelContacts)).toBeVisible();
      expect(screen.getByText(labelContactGroups)).toBeVisible();
      // Offered by the column selector only.
      expect(screen.queryByText(labelMenuAccesses)).not.toBeInTheDocument();
    });

    it('centers the counts and shows the status with the actions, on the right', async () => {
      await initializeListing();

      const getCenter = (element: Element): number => {
        const { left, width } = element.getBoundingClientRect();

        return left + width / 2;
      };
      const getCell = (element: Element): Element =>
        element.closest('.MuiTableCell-root') as Element;

      const row = screen
        .getByText('Operators')
        .closest('.MuiTableRow-root') as HTMLElement;

      [
        [labelContacts, '2'],
        [labelContactGroups, '1']
      ].forEach(([label, count]) => {
        const header = screen.getByText(label);
        const value = within(row).getByText(count);

        expect(getCenter(header)).toBeCloseTo(getCenter(getCell(header)), 0);
        expect(getCenter(value)).toBeCloseTo(getCenter(getCell(value)), 0);
        expect(getCenter(value)).toBeCloseTo(getCenter(header), 0);
      });

      const header = screen.getByText(labelActions);
      const deletion = screen.getByTestId(listingDataTestIds.row.delete(1));
      const toggle = screen.getByTestId(
        listingDataTestIds.row.enableDisable(1)
      );

      expect(screen.queryByText(labelEnableDisable)).not.toBeInTheDocument();
      expect(getCell(toggle)).toBe(getCell(deletion));
      expect(toggle.getBoundingClientRect().left).toBeGreaterThan(
        deletion.getBoundingClientRect().right
      );
      expect(
        getCell(header).getBoundingClientRect().right -
          header.getBoundingClientRect().right
      ).toBeLessThan(12);
    });

    it('searches the name or the alias', async () => {
      await initializeListing();

      await userEvent.type(screen.getByPlaceholderText(labelSearch), 'ops');

      const { request } = await waitForRequest('@getAccessGroups');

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

      const { request } = await waitForRequest('@getAccessGroups');

      expect(request.url.searchParams.get('activated')).toBe('true');
    });

    it('welcomes when there is no group', async () => {
      initialize({ isEmpty: true });

      expect(await screen.findByText(labelWelcomeToAccessRules)).toBeVisible();
    });
  });
};
