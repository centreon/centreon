import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { listingDataTestIds } from '../../../Configuration/ConfigurationBase/Listing/dataTestIds';
import { panelDataTestIds } from '../../../Configuration/ConfigurationBase/Panel/dataTestIds';
import { labelName } from '../translatedLabels';
import { getPanel, initializeListing, openRow } from './initialize';

const warning =
  'Linked to 2 contacts, 1 contact group. Except administrators, they will lose the rights this gives them. 3 identity provider rules will also be deleted.';

const selectRow = async (id: number): Promise<void> => {
  await userEvent.click(screen.getByLabelText(`Select row ${id}`));
};

const openMoreActions = async (): Promise<void> => {
  const button = screen.getByTestId(listingDataTestIds.moreActions);

  await waitFor(() => expect(button).toBeEnabled());
  await userEvent.click(button);
};

export default () => {
  describe('Actions: ', () => {
    it('deletes a group, telling who loses rights', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.delete(1))
      );

      expect(await screen.findByText(warning)).toBeVisible();

      await userEvent.click(screen.getByTestId('confirm'));
      await waitForRequest('@deleteAccessGroup1');

      expect(await screen.findByText('Access rule deleted')).toBeVisible();
    });

    it('tells the same from the opened group', async () => {
      await initializeListing();
      await openRow('Operators', 1);
      await userEvent.click(await screen.findByTestId(panelDataTestIds.delete));

      expect(await screen.findByText(warning)).toBeVisible();
    });

    it('speaks of no lost right when only a rule goes with the group', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.delete(2))
      );

      expect(
        await screen.findByText(
          '1 identity provider rule will also be deleted.'
        )
      ).toBeVisible();
    });

    it('says nothing more of a group linked to nobody', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.delete(3))
      );

      const dialog = await screen.findByRole('dialog');

      expect(within(dialog).queryByText(/Linked to/)).not.toBeInTheDocument();
    });

    it('warns of a deletion of several groups, without a total of contacts', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText('Select all'));
      await openMoreActions();
      await userEvent.click(
        await screen.findByTestId(listingDataTestIds.massive.delete)
      );

      expect(
        await screen.findByText(
          'Some of these access rules are linked to contacts or contact groups, which will lose the rights they give. 4 identity provider rules will also be deleted.'
        )
      ).toBeVisible();
    });

    it('duplicates a group', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.duplicate(1))
      );
      await userEvent.click(await screen.findByTestId('confirm'));

      const { request } = await waitForRequest('@duplicateAccessGroups');

      expect(request.body).toEqual({ ids: [1], nb_duplicates: 1 });
      expect(await screen.findByText('Access rule duplicated')).toBeVisible();
    });

    it('names the group that could not be duplicated', async () => {
      await initializeListing({ isCopyPartial: true });

      await userEvent.click(screen.getByLabelText('Select all'));
      await openMoreActions();
      await userEvent.click(
        await screen.findByTestId(listingDataTestIds.massive.duplicate)
      );
      await userEvent.click(await screen.findByTestId('confirm'));
      await waitForRequest('@duplicateAccessGroups');

      expect(await screen.findByText(/Guests \(Name too long\)/)).toBeVisible();
    });

    it('disables and enables a group from its row', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.enableDisable(1))
      );
      const { request: disabled } = await waitForRequest('@patchAccessGroup1');

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.enableDisable(2))
      );
      const { request: enabled } = await waitForRequest('@patchAccessGroup2');

      expect(disabled.body).toEqual({ activated: false });
      expect(enabled.body).toEqual({ activated: true });
    });
  });

  describe('Refused by the API: ', () => {
    it('puts the status switch of a row back', async () => {
      await initializeListing({ isPatchRefused: true });

      const toggle = within(
        screen.getByTestId(listingDataTestIds.row.enableDisable(1))
      ).getByRole('checkbox');

      await userEvent.click(toggle);
      await waitForRequest('@patchAccessGroup1');

      expect(await screen.findByText('Refused')).toBeVisible();
      await waitFor(() => expect(toggle).toBeChecked());
      expect(screen.queryByText('Access rule disabled')).toBeNull();
    });

    it('names what failed on a selection', async () => {
      await initializeListing({ isPatchRefused: true });

      await selectRow(1);
      await openMoreActions();
      await userEvent.click(
        await screen.findByTestId(listingDataTestIds.massive.disable)
      );
      await waitForRequest('@patchAccessGroup1');

      expect(
        await screen.findByText('Failed to disable the access rule')
      ).toBeVisible();
    });
  });

  describe('Permissions: ', () => {
    it('opens a group read-only without write access', async () => {
      await initializeListing({ hasWriteAccess: false });

      expect(screen.queryByTestId('add-resource')).not.toBeInTheDocument();
      expect(
        screen.queryByTestId(listingDataTestIds.row.delete(1))
      ).not.toBeInTheDocument();
      expect(
        within(
          screen.getByTestId(listingDataTestIds.row.enableDisable(1))
        ).getByRole('checkbox')
      ).toBeDisabled();

      await openRow('Operators', 1);

      const panel = await getPanel();

      await waitFor(() =>
        expect(
          within(panel).getByLabelText(labelName, { selector: 'input' })
        ).toBeDisabled()
      );
    });

    it('lets an administrator write whatever the menu gives', async () => {
      await initializeListing({ hasWriteAccess: false, isAdmin: true });

      expect(screen.getByTestId('add-resource')).toBeVisible();
    });
  });
};
