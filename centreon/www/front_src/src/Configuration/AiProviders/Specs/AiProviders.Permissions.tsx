import { screen, waitFor, within } from '@testing-library/react';

import { listingDataTestIds } from '../../ConfigurationBase/Listing/dataTestIds';
import { panelDataTestIds } from '../../ConfigurationBase/Panel/dataTestIds';
import { labelAdd, labelClear } from '../../ConfigurationBase/translatedLabels';
import {
  labelCurrency,
  labelDailyLimit,
  labelDefaultModel,
  labelDefaultModelInputPrice,
  labelEnabled,
  labelFastModel,
  labelFetchModels,
  labelFetchPrices,
  labelReasoningMinimal,
  labelTestConnection,
  labelType
} from '../translatedLabels';
import {
  getApiToken,
  getDescription,
  getField,
  getName,
  getPanel,
  getReasoning,
  getSaveButton,
  initializeListing,
  openProvider
} from './helpers';

// the custom fields of the form, each disabled without the write permission
const customFields = [
  labelType,
  labelDefaultModel,
  labelFastModel,
  labelCurrency,
  labelDefaultModelInputPrice,
  labelDailyLimit
];

const providerActions = [
  labelTestConnection,
  labelFetchModels,
  labelFetchPrices
];

export default (): void => {
  describe('Write permission', () => {
    it('offers the add, delete and enable actions with the AI provider write permission', async () => {
      await initializeListing({ hasWriteAccess: true });

      expect(await screen.findByText('Anthropic production')).toBeVisible();

      expect(screen.getByRole('button', { name: labelAdd })).toBeEnabled();
      expect(
        screen.getByTestId(listingDataTestIds.row.delete(1))
      ).toBeEnabled();
      for (const id of [1, 2]) {
        expect(
          within(
            screen.getByTestId(listingDataTestIds.row.enableDisable(id))
          ).getByRole('checkbox')
        ).toBeEnabled();
      }
    });

    it('offers no add, delete or enable action without the AI provider write permission', async () => {
      await initializeListing({ hasWriteAccess: false });

      expect(await screen.findByText('Anthropic production')).toBeVisible();
      expect(screen.getByText('Mistral fallback')).toBeVisible();

      expect(
        screen.queryByRole('button', { name: labelAdd })
      ).not.toBeInTheDocument();
      for (const id of [1, 2]) {
        expect(
          screen.queryByTestId(listingDataTestIds.row.delete(id))
        ).not.toBeInTheDocument();
        expect(
          screen.queryByTestId(listingDataTestIds.row.enableDisable(id))
        ).not.toBeInTheDocument();
      }
    });

    it('opens an editable form with the AI provider write permission', async () => {
      await openProvider({ hasWriteAccess: true });

      const name = await getName();

      await waitFor(() => expect(name).toHaveValue('Anthropic production'));
      expect(name).toBeEnabled();
      expect(await getDescription()).toBeEnabled();

      // one Enabled switch: the panel header's
      expect(screen.getByTestId(panelDataTestIds.enable)).toBeInTheDocument();
      expect(
        within(await getPanel()).queryByRole('checkbox', { name: labelEnabled })
      ).not.toBeInTheDocument();

      // the type of a stored provider is fixed, the other fields are editable
      for (const label of customFields.filter((field) => field !== labelType)) {
        expect(await getField(label)).toBeEnabled();
      }

      // the stored token is masked, with an action to replace it
      expect(await getApiToken()).toHaveValue('********');
      expect(screen.getByRole('button', { name: labelClear })).toBeVisible();

      for (const action of providerActions) {
        expect(
          screen.getByRole('button', { name: action })
        ).toBeInTheDocument();
      }
      expect(getSaveButton()).toBeInTheDocument();
    });

    it('opens a read-only form without the AI provider write permission', async () => {
      await openProvider({ hasWriteAccess: false });

      // the provider is still loaded and shown: read-only, not empty
      const name = await getName();

      await waitFor(() => expect(name).toHaveValue('Anthropic production'));
      expect(name).toBeDisabled();
      expect(await getDescription()).toBeDisabled();
      expect(
        await within(await getPanel()).findByRole('checkbox', {
          name: labelEnabled
        })
      ).toBeDisabled();
      // the form shows the status: the panel header has no switch here
      expect(
        screen.queryByTestId(panelDataTestIds.enable)
      ).not.toBeInTheDocument();

      for (const label of customFields) {
        expect(await getField(label)).toBeDisabled();
      }
      // shown like the other fields
      expect(await getReasoning('default')).toHaveTextContent(
        labelReasoningMinimal
      );

      expect(await getApiToken()).toBeDisabled();
      expect(
        screen.queryByRole('button', { name: labelClear })
      ).not.toBeInTheDocument();

      // these actions call the provider, which requires the write permission
      for (const action of providerActions) {
        expect(
          screen.queryByRole('button', { name: action })
        ).not.toBeInTheDocument();
      }
      expect(getSaveButton()).not.toBeInTheDocument();
    });
  });
};
