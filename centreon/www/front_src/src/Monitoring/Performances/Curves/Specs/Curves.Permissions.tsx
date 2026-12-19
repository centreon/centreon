import { screen, waitFor, within } from '@testing-library/react';

import { listingDataTestIds } from '../../../../Configuration/ConfigurationBase/Listing/dataTestIds';
import { panelDataTestIds } from '../../../../Configuration/ConfigurationBase/Panel/dataTestIds';
import { labelAddCurve, labelName } from '../translatedLabels';
import initialize, { getPanel, initializeListing, openRow } from './initialize';

export default () => {
  describe('Permissions: ', () => {
    it('shows the curves to a read-only user without any write action', async () => {
      await initializeListing({ hasWriteAccess: false });

      expect(screen.queryByTestId('add-resource')).not.toBeInTheDocument();
      expect(screen.queryByLabelText('Select all')).not.toBeInTheDocument();
      expect(
        screen.queryByTestId(listingDataTestIds.row.delete(2))
      ).not.toBeInTheDocument();
      expect(
        screen.queryByTestId(listingDataTestIds.row.duplicate(2))
      ).not.toBeInTheDocument();
      expect(screen.queryByTestId('make-default_2')).not.toBeInTheDocument();
    });

    it('shows a read-only user the details of a curve, unchangeable', async () => {
      await initializeListing({ hasWriteAccess: false });
      await openRow('Traffic in', 2);

      const name = await within(await getPanel()).findByLabelText(labelName, {
        selector: 'input'
      });

      await waitFor(() => expect(name).toHaveValue('Traffic in'));
      expect(name).toBeDisabled();
      expect(screen.queryByTestId(panelDataTestIds.save)).toBeNull();
      expect(screen.queryByTestId(panelDataTestIds.delete)).toBeNull();
      expect(screen.queryByTestId(panelDataTestIds.duplicate)).toBeNull();
    });

    it('lets an administrator write without the page right', async () => {
      await initializeListing({ hasWriteAccess: false, isAdmin: true });

      expect(screen.getByTestId('add-resource')).toBeVisible();
      expect(
        screen.getByTestId(listingDataTestIds.row.delete(2))
      ).toBeVisible();
    });

    it('does not offer a read-only user to add the first curve', async () => {
      initialize({ hasWriteAccess: false, isEmpty: true });

      expect(
        await screen.findByText('Welcome to the Curves page')
      ).toBeVisible();
      expect(screen.queryByText(labelAddCurve)).not.toBeInTheDocument();
    });
  });
};
