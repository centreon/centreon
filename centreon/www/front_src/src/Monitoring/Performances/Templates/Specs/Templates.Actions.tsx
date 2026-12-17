import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { listingDataTestIds } from '../../../../Configuration/ConfigurationBase/Listing/dataTestIds';
import { panelDataTestIds } from '../../../../Configuration/ConfigurationBase/Panel/dataTestIds';
import {
  labelDelete,
  labelDuplicate
} from '../../../../Configuration/ConfigurationBase/translatedLabels';
import { labelDefaultTemplateChanged } from '../translatedLabels';
import initialize, { initializeListing, openRow } from './initialize';

const openMassiveAction = async (label: string): Promise<void> => {
  await userEvent.click(screen.getByTestId(listingDataTestIds.moreActions));

  const menu = (await screen.findAllByRole('menu')).at(-1) as HTMLElement;

  await userEvent.click(within(menu).getByText(label));
};

const storageWarning =
  'Used by 12 services, 1 meta service, which will then use the default template.';

export default () => {
  describe('Actions: ', () => {
    it('deletes a template, telling what falls back to the default one', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.delete(2))
      );

      expect(await screen.findByText(storageWarning)).toBeVisible();

      await userEvent.click(screen.getByTestId('confirm'));

      const { request } = await waitForRequest('@deleteTemplate2');

      expect(request.url.pathname).toContain(
        '/api/configuration/graph_templates/2'
      );
      expect(request.url.pathname).not.toContain('/api/latest');
      expect(await screen.findByText('Graph template deleted')).toBeVisible();
    });

    it('says nothing more of a template nothing uses', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.delete(3))
      );

      const dialog = await screen.findByRole('dialog');

      expect(within(dialog).getByText('Temperature')).toBeVisible();
      expect(within(dialog).queryByText(/Used by/)).not.toBeInTheDocument();
    });

    it('warns the same way from the opened template', async () => {
      await initializeListing();
      await openRow('Storage', 2);

      await userEvent.click(await screen.findByTestId(panelDataTestIds.delete));

      expect(await screen.findByText(storageWarning)).toBeVisible();
    });

    it('offers no delete on the default template, which can still be duplicated', async () => {
      await initializeListing();

      expect(
        screen.queryByTestId(listingDataTestIds.row.delete(1))
      ).not.toBeInTheDocument();
      expect(
        screen.getByTestId(listingDataTestIds.row.duplicate(1))
      ).toBeVisible();
    });

    it('duplicates a template as many times as asked', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.duplicate(2))
      );
      await userEvent.click(await screen.findByTestId('confirm'));

      const { request } = await waitForRequest('@duplicateTemplates');

      expect(request.url.pathname).toContain(
        '/api/configuration/graph_templates/_duplicate'
      );
      expect(request.body).toEqual({ ids: [2], nb_duplicates: 1 });
    });

    it('makes a template the default one from its row', async () => {
      await initializeListing();

      expect(screen.queryByTestId('make-default_1')).not.toBeInTheDocument();

      const listingsRead = getRequestCalls('@getTemplates').length;

      await userEvent.click(screen.getByTestId('make-default_3'));

      const { request } = await waitForRequest('@patchTemplate3');

      expect(request.body).toEqual({ is_default: true });
      expect(
        await screen.findByText(labelDefaultTemplateChanged)
      ).toBeVisible();
      // Two rows changed: the listing is read again.
      await waitFor(() =>
        expect(getRequestCalls('@getTemplates').length).toBeGreaterThan(
          listingsRead
        )
      );
    });

    it('deletes a selection one template at a time, warning of what the others leave', async () => {
      // Made the default by someone else since the listing was read.
      await initializeListing({ deleteRefused: [3] });

      await userEvent.click(screen.getByLabelText('Select all'));
      await openMassiveAction(labelDelete);

      // The default one is left out of the selection, and so is what uses it.
      expect(await screen.findByText(storageWarning)).toBeVisible();

      await userEvent.click(screen.getByTestId('confirm'));

      await waitForRequest('@deleteTemplate2');
      await waitForRequest('@deleteTemplate3');

      expect(getRequestCalls('@deleteTemplate1')).toHaveLength(0);
      expect(
        await screen.findByText('Failed to delete: Temperature')
      ).toBeVisible();
    });

    it('names the template a selection could not duplicate', async () => {
      await initializeListing({
        duplicateMembers: [{ status: 204 }, { source_id: 3, status: 422 }]
      });

      await userEvent.click(screen.getByLabelText('Select all'));
      await openMassiveAction(labelDuplicate);
      await userEvent.click(await screen.findByTestId('confirm'));

      const { request } = await waitForRequest('@duplicateTemplates');

      expect(request.body).toEqual({ ids: [2, 3], nb_duplicates: 1 });
      expect(
        await screen.findByText('Failed to duplicate: Temperature')
      ).toBeVisible();
    });

    it('reports a duplication the API refused', async () => {
      await initializeListing({
        duplicateMembers: [{ source_id: 2, status: 404 }]
      });

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.duplicate(2))
      );
      await userEvent.click(await screen.findByTestId('confirm'));

      await waitForRequest('@duplicateTemplates');

      expect(
        await screen.findByText('Failed to duplicate the graph template')
      ).toBeVisible();
    });

    it('reports a listing the API could not serve', async () => {
      initialize({ listFails: true });

      await waitForRequest('@getTemplates');

      expect(await screen.findByText('Internal error')).toBeVisible();
    });
  });
};
