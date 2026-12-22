import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { listingDataTestIds } from '../../ConfigurationBase/Listing/dataTestIds';
import {
  labelDelete,
  labelDisable,
  labelDuplicate,
  labelEnable,
  labelFailedToDeleteSomeResources
} from '../../ConfigurationBase/translatedLabels';
import initialize from './initialize';

const selectAll = async (): Promise<void> => {
  await userEvent.click(screen.getByLabelText('Select all'));
};

const openMoreActions = async (): Promise<HTMLElement> => {
  await userEvent.click(screen.getByTestId(listingDataTestIds.moreActions));

  // The last one opened: a closing menu may still be in the page.
  return (await screen.findAllByRole('menu')).at(-1) as HTMLElement;
};

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getAllServiceGroups');
  await screen.findByText('web-sg');
};

export default () => {
  describe('Actions: ', () => {
    it('deletes a service group through the confirmation modal', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.delete(1))
      );
      await userEvent.click(await screen.findByTestId('confirm'));

      const { request } = await waitForRequest('@deleteServiceGroup1');

      expect(request.url.pathname).toContain(
        '/api/configuration/service_groups/1'
      );
      expect(request.url.pathname).not.toContain('/api/latest');
    });

    it('duplicates a service group once, with no body', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.duplicate(1))
      );
      await userEvent.click(await screen.findByTestId('confirm'));

      const { request } = await waitForRequest('@duplicateServiceGroup1');

      expect(request.url.pathname).toContain(
        '/api/configuration/service_groups/1/_duplicate'
      );
      expect(request.body).toBeFalsy();
    });

    it('disables an activated service group from the row toggle', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.enableDisable(1))
      );

      const { request } = await waitForRequest('@patchServiceGroup1');

      expect(request.body).toEqual({ activated: false });
    });

    it('enables a deactivated service group from the row toggle', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.enableDisable(2))
      );

      const { request } = await waitForRequest('@patchServiceGroup2');

      expect(request.body).toEqual({ activated: true });
    });

    it('offers delete, duplicate, enable and disable, but no mass change', async () => {
      await initializeListing();

      await selectAll();

      const menu = await openMoreActions();

      expect(
        within(menu)
          .getAllByRole('menuitem')
          .map((entry) => entry.textContent)
      ).toEqual([labelDuplicate, labelEnable, labelDisable, labelDelete]);
    });

    it('duplicates every selected service group, one request each', async () => {
      await initializeListing();

      await selectAll();

      const menu = await openMoreActions();

      await userEvent.click(within(menu).getByText(labelDuplicate));
      await userEvent.click(await screen.findByTestId('confirm'));

      await waitForRequest('@duplicateServiceGroup1');
      const { request } = await waitForRequest('@duplicateServiceGroup3');

      expect(request.body).toBeFalsy();
    });

    it('disables every selected service group, one request each', async () => {
      await initializeListing();

      await selectAll();

      const menu = await openMoreActions();

      // No confirmation: as the row toggle, it applies at once.
      await userEvent.click(within(menu).getByText(labelDisable));

      const { request: first } = await waitForRequest('@patchServiceGroup1');
      const { request: last } = await waitForRequest('@patchServiceGroup3');

      expect(first.body).toEqual({ activated: false });
      expect(last.body).toEqual({ activated: false });
    });

    it('deletes every selected service group and names the ones refused', async () => {
      await initializeListing({ deleteFails: [3] });

      await selectAll();

      const menu = await openMoreActions();

      await userEvent.click(within(menu).getByText(labelDelete));
      await userEvent.click(await screen.findByTestId('confirm'));

      await waitForRequest('@deleteServiceGroup1');
      await waitForRequest('@deleteServiceGroup3');

      expect(
        await screen.findByText(
          new RegExp(`${labelFailedToDeleteSomeResources}.*mail-sg`)
        )
      ).toBeVisible();
    });

    describe('Read-only ACL user: ', () => {
      beforeEach(async () => {
        await initializeListing({ hasWriteAccess: false });
      });

      it('keeps the toggle, disabled', () => {
        expect(
          within(
            screen.getByTestId(listingDataTestIds.row.enableDisable(1))
          ).getByRole('checkbox')
        ).toBeDisabled();
      });

      it('hides the add button, more actions and the row write actions', () => {
        expect(
          screen.queryByTestId(listingDataTestIds.moreActions)
        ).not.toBeInTheDocument();
        expect(screen.queryByTestId('add-resource')).not.toBeInTheDocument();
        expect(
          screen.queryByTestId(listingDataTestIds.row.delete(1))
        ).not.toBeInTheDocument();
        expect(
          screen.queryByTestId(listingDataTestIds.row.duplicate(1))
        ).not.toBeInTheDocument();
      });

      it('still opens a group from its row', async () => {
        await userEvent.click(screen.getByText('web-sg'));

        await waitForRequest('@getServiceGroup1');

        await waitFor(() => expect(window.location.search).toContain('id=1'));
      });
    });
  });
};
