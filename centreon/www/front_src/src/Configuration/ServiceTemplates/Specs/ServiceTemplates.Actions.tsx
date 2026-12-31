import {
  getRequestCalls,
  interceptAPIRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { selectedRowsAtom } from '../../ConfigurationBase/Listing/atoms';
import { listingDataTestIds } from '../../ConfigurationBase/Listing/dataTestIds';
import {
  labelActions,
  labelDelete,
  labelDuplicate,
  labelMassChange
} from '../../ConfigurationBase/translatedLabels';
import { getServiceTemplateEndpoint } from '../api/endpoints';
import { labelName } from '../translatedLabels';
import initialize, { getHeaderLabels } from './initialize';

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<ReturnType<typeof initialize>> => {
  const result = initialize(props);

  await waitForRequest('@getAllServiceTemplates');
  await screen.findByText('generic-service-custom');

  return result;
};

const openMoreActions = async (): Promise<HTMLElement> => {
  await userEvent.click(screen.getByTestId(listingDataTestIds.moreActions));

  // The last one opened: a closing menu may still be in the page.
  return (await screen.findAllByRole('menu')).at(-1) as HTMLElement;
};

const runOnSelection = async (label: string): Promise<void> => {
  const menu = await openMoreActions();

  await userEvent.click(within(menu).getByText(label));
  await userEvent.click(await screen.findByTestId('confirm'));
};

const listingCalls = (): number =>
  getRequestCalls('getAllServiceTemplates').length;

export default () => {
  describe('Actions: ', () => {
    it('offers duplicate and delete on an unlocked template', async () => {
      await initializeListing();

      [1, 2].forEach((id) => {
        expect(
          screen.getByTestId(listingDataTestIds.row.duplicate(id))
        ).toBeVisible();
        expect(
          screen.getByTestId(listingDataTestIds.row.delete(id))
        ).toBeVisible();
      });
    });

    it('offers duplicate, delete and mass change for a selection, and no activation', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText('Select row 1'));

      const menu = await openMoreActions();

      expect(
        within(menu)
          .getAllByRole('menuitem')
          .map((entry) => entry.textContent)
      ).toEqual([labelDuplicate, labelDelete, labelMassChange]);
    });

    describe('Locked template: ', () => {
      it('offers neither duplicate nor delete', async () => {
        await initializeListing();

        expect(
          screen.queryByTestId(listingDataTestIds.row.duplicate(3))
        ).not.toBeInTheDocument();
        expect(
          screen.queryByTestId(listingDataTestIds.row.delete(3))
        ).not.toBeInTheDocument();
      });

      // A disabled checkbox alone would not keep select-all off the row.
      it('cannot be selected, select-all included', async () => {
        const { store } = await initializeListing();

        expect(screen.getByLabelText('Select row 3')).toBeDisabled();

        await userEvent.click(screen.getByLabelText('Select all'));

        await waitFor(() => {
          expect(screen.getByLabelText('Select row 1')).toBeChecked();
        });
        expect(screen.getByLabelText('Select row 3')).not.toBeChecked();
        expect(
          (store.get(selectedRowsAtom) as Array<{ id: number }>).map(
            ({ id }) => id
          )
        ).toEqual([1, 2]);
      });
    });

    describe('Delete: ', () => {
      it('deletes a template from its row through the confirmation', async () => {
        await initializeListing();
        const callsBefore = listingCalls();

        await userEvent.click(
          screen.getByTestId(listingDataTestIds.row.delete(1))
        );
        await userEvent.click(await screen.findByTestId('confirm'));

        const { request } = await waitForRequest('@deleteServiceTemplate1');

        expect(request.url.pathname).toBe(
          '/api/configuration/service_templates/1'
        );
        expect(
          await screen.findByText('Service template deleted')
        ).toBeVisible();
        await waitFor(() =>
          expect(listingCalls()).toBeGreaterThan(callsBefore)
        );
        expect(getRequestCalls('deleteServiceTemplate2')).toHaveLength(0);
      });

      it('deletes a selection with one request per template, never the locked one', async () => {
        const { store } = await initializeListing();

        await userEvent.click(screen.getByLabelText('Select all'));
        await runOnSelection(labelDelete);

        await waitForRequest('@deleteServiceTemplate1');
        await waitForRequest('@deleteServiceTemplate2');

        expect(
          await screen.findByText('Service templates deleted')
        ).toBeVisible();
        expect(getRequestCalls('deleteServiceTemplate3')).toHaveLength(0);
        expect(store.get(selectedRowsAtom)).toEqual([]);
      });

      it('names the template that failed and still deletes the others', async () => {
        await initializeListing();
        interceptAPIRequest({
          alias: 'deleteServiceTemplate2',
          method: Method.DELETE,
          path: `**${getServiceTemplateEndpoint({ id: 2 })}`,
          response: { code: 404, message: 'Service template not found' },
          statusCode: 404
        });

        await userEvent.click(screen.getByLabelText('Select row 1'));
        await userEvent.click(screen.getByLabelText('Select row 2'));
        await runOnSelection(labelDelete);

        await waitForRequest('@deleteServiceTemplate1');
        await waitForRequest('@deleteServiceTemplate2');

        const warning = await screen.findByText(
          'Failed to delete: generic-service'
        );

        expect(warning.closest('[role="alert"]')).not.toBeNull();
      });
    });

    describe('Duplicate: ', () => {
      it('duplicates a template from its row, with no body', async () => {
        await initializeListing();

        await userEvent.click(
          screen.getByTestId(listingDataTestIds.row.duplicate(1))
        );
        await userEvent.click(await screen.findByTestId('confirm'));

        const { request } = await waitForRequest('@duplicateServiceTemplate1');

        expect(request.url.pathname).toBe(
          '/api/configuration/service_templates/1/_duplicate'
        );
        expect(request.body).toBeFalsy();
      });

      it('duplicates a selection with one request per template, never the locked one', async () => {
        await initializeListing();

        await userEvent.click(screen.getByLabelText('Select all'));
        await runOnSelection(labelDuplicate);

        await waitForRequest('@duplicateServiceTemplate1');
        await waitForRequest('@duplicateServiceTemplate2');

        expect(getRequestCalls('duplicateServiceTemplate3')).toHaveLength(0);
      });
    });

    describe('Read-only user: ', () => {
      beforeEach(async () => {
        await initializeListing({ hasWriteAccess: false });
      });

      it('hides the add button and more actions', () => {
        expect(screen.queryByTestId('add-resource')).not.toBeInTheDocument();
        expect(
          screen.queryByTestId(listingDataTestIds.moreActions)
        ).not.toBeInTheDocument();
      });

      it('offers no selection and no row action, nor their column', () => {
        expect(screen.queryByLabelText('Select all')).not.toBeInTheDocument();
        expect(
          screen.queryByTestId(listingDataTestIds.row.delete(1))
        ).not.toBeInTheDocument();
        expect(
          screen.queryByTestId(listingDataTestIds.row.duplicate(1))
        ).not.toBeInTheDocument();

        // Positive on the remaining headers, so an empty head cannot pass.
        const headers = getHeaderLabels();

        expect(headers).toContain(labelName);
        expect(headers).not.toContain(labelActions);
      });
    });
  });
};
