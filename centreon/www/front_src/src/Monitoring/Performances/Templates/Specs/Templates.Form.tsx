import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { panelDataTestIds } from '../../../../Configuration/ConfigurationBase/Panel/dataTestIds';
import {
  labelAddTemplate,
  labelBaseHelper,
  labelComment,
  labelDefaultTemplate,
  labelDefaultTemplateHelper,
  labelDefaultTemplateLocked,
  labelMinimumValue,
  labelMinimumValueHelper,
  labelName,
  labelRequired
} from '../translatedLabels';
import {
  getPanel,
  getSaveButton,
  initializeListing,
  openCreationForm,
  openRow,
  refusedMessage
} from './initialize';

// What a template given a name alone sends.
const defaultPayload = {
  base: 1000,
  comment: null,
  is_default: false,
  minimum_value: null,
  name: 'Network'
};

const getField = async (label: string): Promise<HTMLInputElement> =>
  within(await getPanel()).getByLabelText(label, {
    selector: 'input, textarea'
  }) as HTMLInputElement;

const save = async (): Promise<void> => {
  const saveButton = await getSaveButton();

  await waitFor(() => expect(saveButton).toBeEnabled());
  await userEvent.click(saveButton);
};

export default () => {
  describe('Creation: ', () => {
    it('creates a template from a name, in base 1000 with no minimum', async () => {
      await initializeListing();
      await openCreationForm();

      expect(
        await screen.findByTestId(panelDataTestIds.header)
      ).toHaveTextContent(labelAddTemplate);
      expect(await getField('1000')).toBeChecked();
      expect(screen.getByText(labelBaseHelper)).toBeVisible();
      expect(screen.getByText(labelMinimumValueHelper)).toBeVisible();
      expect(screen.getByText(labelDefaultTemplateHelper)).toBeVisible();

      await userEvent.type(await getField(labelName), ' Network ');
      await save();

      const { request } = await waitForRequest('@createTemplate');

      expect(request.url.pathname).toContain(
        '/api/configuration/graph_templates'
      );
      expect(request.url.pathname).not.toContain('/api/latest');
      expect(request.body).toEqual(defaultPayload);

      expect(await screen.findByText('Graph template created')).toBeVisible();
      await waitFor(() =>
        expect(
          screen.queryByTestId(panelDataTestIds.content)
        ).not.toBeInTheDocument()
      );
    });

    it('creates a template in base 1024 drawn from a decimal minimum', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.type(await getField(labelName), 'Network');
      await userEvent.click(await getField('1024'));
      await userEvent.type(await getField(labelMinimumValue), '-0.5');
      await userEvent.type(await getField(labelComment), 'Interfaces');
      await save();

      const { request } = await waitForRequest('@createTemplate');

      expect(request.body).toEqual({
        ...defaultPayload,
        base: 1024,
        comment: 'Interfaces',
        minimum_value: -0.5
      });
    });

    it('creates the default template', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.type(await getField(labelName), 'Network');
      await userEvent.click(await getField(labelDefaultTemplate));
      await save();

      const { request } = await waitForRequest('@createTemplate');

      expect(request.body).toEqual({ ...defaultPayload, is_default: true });
    });

    it('keeps the form open on what the API refused', async () => {
      await initializeListing({ createFailsWith: 409 });
      await openCreationForm();

      await userEvent.type(await getField(labelName), 'Storage');
      await save();

      await waitForRequest('@createTemplate');

      expect(await screen.findByText(refusedMessage)).toBeVisible();
      expect(screen.getByTestId(panelDataTestIds.header)).toHaveTextContent(
        labelAddTemplate
      );
      expect(await getField(labelName)).toHaveValue('Storage');
    });
  });

  describe('Validation: ', () => {
    it('requires a name', async () => {
      await initializeListing();
      await openCreationForm();

      const name = await getField(labelName);

      await userEvent.type(name, 'a');
      await userEvent.clear(name);
      await userEvent.tab();

      expect(await screen.findByText(labelRequired)).toBeVisible();
      expect(await getSaveButton()).toBeDisabled();
    });

    it('refuses a name longer than the API stores', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.click(await getField(labelName));
      await userEvent.paste('a'.repeat(201));
      await userEvent.tab();

      expect(await screen.findByText('At most 200 characters')).toBeVisible();
      expect(await getSaveButton()).toBeDisabled();
    });
  });

  describe('Edition: ', () => {
    it('opens a template on what the API holds and saves a partial update', async () => {
      await initializeListing();
      await openRow('Storage', 2);

      expect(
        await screen.findByTestId(panelDataTestIds.header)
      ).toHaveTextContent('Storage');

      await waitFor(async () =>
        expect(await getField(labelName)).toHaveValue('Storage')
      );
      expect(await getField('1024')).toBeChecked();
      expect(await getField(labelComment)).toHaveValue('Disks and memory');

      // Zero is a minimum: emptied, the template has none.
      const minimumValue = await getField(labelMinimumValue);

      expect(minimumValue).toHaveValue(0);

      await userEvent.clear(minimumValue);
      await save();

      const { request } = await waitForRequest('@patchTemplate2');

      expect(request.url.pathname).not.toContain('/api/latest');
      expect(request.body).toEqual({
        base: 1024,
        comment: 'Disks and memory',
        is_default: false,
        minimum_value: null,
        name: 'Storage'
      });
      expect(await screen.findByText('Graph template updated')).toBeVisible();
    });

    it('keeps the default template the default until another one takes over', async () => {
      await initializeListing();
      await openRow('Default_Performance', 1);

      // Skeletons stand in for the fields until the detail is read.
      await waitFor(async () =>
        expect(await getField(labelDefaultTemplate)).toBeChecked()
      );
      expect(await getField(labelDefaultTemplate)).toBeDisabled();
      expect(screen.getByText(labelDefaultTemplateLocked)).toBeVisible();

      // Deleting it is refused, duplicating it is not.
      expect(screen.queryByTestId(panelDataTestIds.delete)).toBeNull();
      expect(screen.getByTestId(panelDataTestIds.duplicate)).toBeVisible();
    });
  });
};
