import { screen, waitFor, within } from '@testing-library/react';

import { listingDataTestIds } from '../../../../Configuration/ConfigurationBase/Listing/dataTestIds';
import { panelDataTestIds } from '../../../../Configuration/ConfigurationBase/Panel/dataTestIds';
import {
  labelAddTemplate,
  labelName,
  labelWelcomeToTemplates
} from '../translatedLabels';
import initialize, { getPanel, initializeListing, openRow } from './initialize';

export default () => {
  describe('Permissions: ', () => {
    it('shows the templates to a read-only user without any write action', async () => {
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

    it('shows a read-only user the details of a template, unchangeable', async () => {
      await initializeListing({ hasWriteAccess: false });
      await openRow('Storage', 2);

      const panel = await getPanel();
      // Skeletons stand in for the fields until the detail is read.
      const name = await within(panel).findByLabelText(labelName, {
        selector: 'input'
      });

      await waitFor(() => expect(name).toHaveValue('Storage'));
      expect(name).toBeDisabled();
      expect(
        within(panel).getByLabelText('1000', { selector: 'input' })
      ).toBeDisabled();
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

    it('does not offer a read-only user to add the first template', async () => {
      initialize({ hasWriteAccess: false, isEmpty: true });

      expect(await screen.findByText(labelWelcomeToTemplates)).toBeVisible();
      expect(screen.queryByText(labelAddTemplate)).not.toBeInTheDocument();
    });
  });
};
