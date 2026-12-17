import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { listingDataTestIds } from '../../ConfigurationBase/Listing/dataTestIds';
import {
  labelAlias,
  labelEnableDisable,
  labelName
} from '../../ConfigurationBase/translatedLabels';
import {
  labelCreateServiceGroup,
  labelServiceGroups,
  labelServiceGroupsDescription,
  labelWelcomeToServiceGroups
} from '../translatedLabels';
import initialize from './initialize';
import { getListingWithoutAliasResponse } from './utils';

export default () => {
  describe('Listing: ', () => {
    it('reads the listing from API Platform, not the Core route', async () => {
      initialize();

      // The intercept glob matches the Core base too, so assert the URL.
      const { request } = await waitForRequest('@getAllServiceGroups');

      expect(request.url.pathname).toContain(
        '/api/configuration/service_groups'
      );
      expect(request.url.pathname).not.toContain('/api/latest');
      expect(request.url.searchParams.get('page')).toBe('1');
      expect(request.url.searchParams.get('itemsPerPage')).toBe('10');

      expect(await screen.findByText(labelServiceGroups)).toBeVisible();
      expect(screen.getByText(labelServiceGroupsDescription)).toBeVisible();
    });

    it('sorts on the name by default', async () => {
      initialize();

      const { request } = await waitForRequest('@getAllServiceGroups');

      expect(request.url.searchParams.get('sort[name]')).toBe('asc');
    });

    it('does not sort on the alias, which the API cannot', async () => {
      initialize();

      await waitForRequest('@getAllServiceGroups');
      await screen.findByText('web-sg');

      expect(screen.getByLabelText(`Column ${labelName}`)).toBeVisible();
      expect(
        screen.queryByLabelText(`Column ${labelAlias}`)
      ).not.toBeInTheDocument();
    });

    it('displays the name, the alias and the status of each group', async () => {
      initialize();

      await waitForRequest('@getAllServiceGroups');

      expect(await screen.findByText('web-sg')).toBeVisible();
      expect(screen.getByText('Web services')).toBeVisible();
      expect(screen.getByText('db-sg')).toBeVisible();
      expect(screen.getByText('Database services')).toBeVisible();

      expect(screen.getByText(labelAlias)).toBeVisible();
      expect(
        screen.getByTestId(listingDataTestIds.row.enableDisable(1))
      ).toBeVisible();
    });

    it('lists a group that has no alias', async () => {
      initialize({ listingResponse: getListingWithoutAliasResponse() });

      await waitForRequest('@getAllServiceGroups');

      expect(await screen.findByText('no-alias-sg')).toBeVisible();
      expect(screen.getByText('web-sg')).toBeVisible();
    });

    it('sorts on the status through `activated`', async () => {
      initialize();

      await waitForRequest('@getAllServiceGroups');
      await screen.findByText('web-sg');

      await userEvent.click(
        screen.getByLabelText(`Column ${labelEnableDisable}`)
      );

      const { request } = await waitForRequest('@getAllServiceGroups');

      expect(request.url.searchParams.get('sort[activated]')).not.toBeNull();
      expect(request.url.searchParams.get('sort[is_activated]')).toBeNull();
    });

    it('displays the welcome page when no service group exists', async () => {
      initialize({ isEmpty: true });

      await waitForRequest('@getAllServiceGroups');

      expect(
        await screen.findByText(labelWelcomeToServiceGroups)
      ).toBeVisible();

      const emptyState = screen.getByTestId('data-table-empty-state');

      const create = within(emptyState).getByRole('button', { name: 'create' });

      expect(create).toHaveTextContent(
        new RegExp(`^${labelCreateServiceGroup}$`)
      );
      expect(create).toBeEnabled();
    });
  });
};
