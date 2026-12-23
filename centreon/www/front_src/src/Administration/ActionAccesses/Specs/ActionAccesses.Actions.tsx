import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { listingDataTestIds } from '../../../Configuration/ConfigurationBase/Listing/dataTestIds';
import { labelSomeLoseActionsWarning } from '../translatedLabels';
import { initializeListing, openRow } from './initialize';

const openDeletion = async (id: number): Promise<HTMLElement> => {
  await userEvent.click(screen.getByTestId(listingDataTestIds.row.delete(id)));

  return screen.findByRole('dialog');
};

export default () => {
  describe('Actions: ', () => {
    it('deletes an action access, telling who loses its actions', async () => {
      await initializeListing();

      const dialog = await openDeletion(1);

      expect(
        within(dialog).getByText(
          'Linked to 2 access rules: their members will no longer be able to do these actions.'
        )
      ).toBeVisible();

      await userEvent.click(screen.getByTestId('confirm'));
      await waitForRequest('@deleteActionAccess1');

      expect(await screen.findByText('Action access deleted')).toBeVisible();
    });

    it('warns of nothing when the action access is disabled or not linked', async () => {
      await initializeListing();

      const disabled = await openDeletion(2);

      expect(within(disabled).queryByText(/Linked to/)).toBeNull();

      await userEvent.click(screen.getByTestId('cancel'));
      await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());

      const notLinked = await openDeletion(3);

      expect(within(notLinked).queryByText(/Linked to/)).toBeNull();
    });

    it('warns of a deletion of several action accesses without a total', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText('Select all'));

      const moreActions = screen.getByTestId(listingDataTestIds.moreActions);

      await waitFor(() => expect(moreActions).toBeEnabled());
      await userEvent.click(moreActions);
      await userEvent.click(
        await screen.findByTestId(listingDataTestIds.massive.delete)
      );

      expect(
        await screen.findByText(labelSomeLoseActionsWarning)
      ).toBeVisible();
    });

    it('duplicates an action access', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.duplicate(1))
      );
      await userEvent.click(await screen.findByTestId('confirm'));

      const { request } = await waitForRequest('@duplicateActionAccesses');

      expect(request.body).toEqual({ ids: [1], nb_duplicates: 1 });
      expect(await screen.findByText('Action access duplicated')).toBeVisible();
    });

    it('disables an action access from its row', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.enableDisable(1))
      );

      const { request } = await waitForRequest('@patchActionAccess1');

      expect(request.body).toEqual({ activated: false });
    });
  });

  describe('Refused by the API: ', () => {
    it('puts the status switch of a row back', async () => {
      await initializeListing({ isPatchRefused: true });

      const toggle = within(
        screen.getByTestId(listingDataTestIds.row.enableDisable(1))
      ).getByRole('checkbox');

      await userEvent.click(toggle);
      await waitForRequest('@patchActionAccess1');

      expect(await screen.findByText('Refused')).toBeVisible();
      await waitFor(() => expect(toggle).toBeChecked());
      expect(screen.queryByText('Action access disabled')).toBeNull();
    });
  });

  describe('Permissions: ', () => {
    it('opens an action access read-only without write access', async () => {
      await initializeListing({ hasWriteAccess: false });

      expect(screen.queryByTestId('add-resource')).toBeNull();
      expect(screen.queryByTestId(listingDataTestIds.row.delete(1))).toBeNull();
      expect(
        within(
          screen.getByTestId(listingDataTestIds.row.enableDisable(1))
        ).getByRole('checkbox')
      ).toBeDisabled();

      await openRow('Operators', 1);

      expect(
        await screen.findByTestId('action-category-global')
      ).toBeDisabled();

      // The actions can still be read.
      await userEvent.click(
        screen.getByTestId('action-category-toggle-global')
      );

      expect(screen.getByTestId('action-top_counter')).toBeDisabled();
      expect(screen.getByTestId('action-top_counter')).toBeChecked();
    });

    it('lets an administrator write whatever the menu gives', async () => {
      await initializeListing({ hasWriteAccess: false, isAdmin: true });

      expect(screen.getByTestId('add-resource')).toBeVisible();
    });
  });
};
