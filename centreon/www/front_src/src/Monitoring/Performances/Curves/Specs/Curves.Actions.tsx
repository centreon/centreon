import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { listingDataTestIds } from '../../../../Configuration/ConfigurationBase/Listing/dataTestIds';
import { labelDelete } from '../../../../Configuration/ConfigurationBase/translatedLabels';
import { labelDefaultCurveChanged } from '../translatedLabels';
import initialize, { initializeListing } from './initialize';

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

    it('deletes a selection one curve at a time, naming the one refused', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText('Select all'));
      await userEvent.click(screen.getByTestId(listingDataTestIds.moreActions));

      const menu = (await screen.findAllByRole('menu')).at(-1) as HTMLElement;

      await userEvent.click(within(menu).getByText(labelDelete));
      await userEvent.click(await screen.findByTestId('confirm'));

      await waitForRequest('@deleteCurve1');
      await waitForRequest('@deleteCurve2');
      await waitForRequest('@deleteCurve3');

      expect(
        await screen.findByText('Failed to delete: Fallback')
      ).toBeVisible();
    });

    it('reports a listing the API could not serve', async () => {
      initialize({ listFails: true });

      await waitForRequest('@getCurves');

      expect(await screen.findByText('Internal error')).toBeVisible();
    });
  });
};
