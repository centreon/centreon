import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { listingDataTestIds } from '../../../../Configuration/ConfigurationBase/Listing/dataTestIds';
import {
  labelDelete,
  labelDuplicate
} from '../../../../Configuration/ConfigurationBase/translatedLabels';
import { labelDefaultCurveChanged } from '../translatedLabels';
import initialize, { initializeListing, refusedMessage } from './initialize';

const openMassiveAction = async (label: string): Promise<void> => {
  await userEvent.click(screen.getByTestId(listingDataTestIds.moreActions));

  const menu = (await screen.findAllByRole('menu')).at(-1) as HTMLElement;

  await userEvent.click(within(menu).getByText(label));
};

export default () => {
  describe('Actions: ', () => {
    it('deletes a curve through the confirmation modal', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.delete(2))
      );
      await userEvent.click(await screen.findByTestId('confirm'));

      const { request } = await waitForRequest('@deleteCurve2');

      expect(request.url.pathname).toContain(
        '/api/configuration/graph_curves/2'
      );
      expect(request.url.pathname).not.toContain('/api/latest');
      expect(await screen.findByText('Curve deleted')).toBeVisible();
    });

    it('offers no delete on the default curve, which can still be duplicated', async () => {
      await initializeListing();

      expect(
        screen.queryByTestId(listingDataTestIds.row.delete(1))
      ).not.toBeInTheDocument();
      expect(
        screen.getByTestId(listingDataTestIds.row.duplicate(1))
      ).toBeVisible();
    });

    it('duplicates a curve as many times as asked', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByTestId(listingDataTestIds.row.duplicate(2))
      );
      await userEvent.click(await screen.findByTestId('confirm'));

      const { request } = await waitForRequest('@duplicateCurves');

      expect(request.url.pathname).toContain(
        '/api/configuration/graph_curves/_duplicate'
      );
      expect(request.body).toEqual({ ids: [2], nb_duplicates: 1 });
    });

    it('makes a curve the default one from its row', async () => {
      await initializeListing();

      expect(screen.queryByTestId('make-default_1')).not.toBeInTheDocument();

      await userEvent.click(screen.getByTestId('make-default_3'));

      const { request } = await waitForRequest('@patchCurve3');

      expect(request.body).toEqual({ is_default: true });
      expect(await screen.findByText(labelDefaultCurveChanged)).toBeVisible();
    });

    it('takes the new default out of the selection, as it cannot be deleted', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText('Select row 2'));
      await userEvent.click(screen.getByLabelText('Select row 3'));
      await userEvent.click(screen.getByTestId('make-default_3'));

      await waitForRequest('@patchCurve3');

      await waitFor(() =>
        expect(screen.getByLabelText('Select row 3')).not.toBeChecked()
      );
      expect(screen.getByLabelText('Select row 2')).toBeChecked();
    });

    it('leaves the default curve out of a selection', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText('Select all'));
      await openMassiveAction(labelDelete);
      await userEvent.click(await screen.findByTestId('confirm'));

      await waitForRequest('@deleteCurve2');
      await waitForRequest('@deleteCurve3');

      expect(getRequestCalls('@deleteCurve1')).toHaveLength(0);
      expect(await screen.findByText('Curves deleted')).toBeVisible();
    });

    it('deletes a selection one curve at a time, naming the one refused', async () => {
      // Made the default by someone else since the listing was read.
      await initializeListing({ deleteRefused: [3] });

      await userEvent.click(screen.getByLabelText('Select all'));
      await openMassiveAction(labelDelete);
      await userEvent.click(await screen.findByTestId('confirm'));

      await waitForRequest('@deleteCurve2');
      await waitForRequest('@deleteCurve3');

      expect(
        await screen.findByText('Failed to delete: Packet loss')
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

      await waitForRequest('@duplicateCurves');

      expect(
        await screen.findByText('Failed to duplicate the curve')
      ).toBeVisible();
      expect(screen.queryByText('Curve duplicated')).not.toBeInTheDocument();
    });

    it('names the curve a selection could not duplicate', async () => {
      await initializeListing({
        duplicateMembers: [{ status: 204 }, { source_id: 3, status: 422 }]
      });

      await userEvent.click(screen.getByLabelText('Select all'));
      await openMassiveAction(labelDuplicate);
      await userEvent.click(await screen.findByTestId('confirm'));

      const { request } = await waitForRequest('@duplicateCurves');

      expect(request.body).toEqual({ ids: [2, 3], nb_duplicates: 1 });
      expect(
        await screen.findByText('Failed to duplicate: Packet loss')
      ).toBeVisible();
    });

    it('reports a default the API could not change', async () => {
      await initializeListing({ patchFailsWith: 500 });

      await userEvent.click(screen.getByTestId('make-default_3'));

      await waitForRequest('@patchCurve3');

      expect(await screen.findByText(refusedMessage)).toBeVisible();
      expect(
        screen.queryByText(labelDefaultCurveChanged)
      ).not.toBeInTheDocument();
    });

    it('reports a listing the API could not serve', async () => {
      initialize({ listFails: true });

      await waitForRequest('@getCurves');

      expect(await screen.findByText('Internal error')).toBeVisible();
    });
  });
};
