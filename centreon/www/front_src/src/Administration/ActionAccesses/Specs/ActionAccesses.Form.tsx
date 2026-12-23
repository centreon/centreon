import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { panelDataTestIds } from '../../../Configuration/ConfigurationBase/Panel/dataTestIds';
import { labelAlreadyExists } from '../../../Configuration/ConfigurationBase/translatedLabels';
import {
  labelActionsNotLoaded,
  labelDescription,
  labelForbiddenCharacters,
  labelName,
  labelNoActionFound,
  labelRequired,
  labelRules,
  labelSearchAction
} from '../translatedLabels';
import {
  getPanel,
  initializeListing,
  openCreationForm,
  openRow
} from './initialize';

const getField = async (label: string): Promise<HTMLInputElement> =>
  within(await getPanel()).getByLabelText(new RegExp(`^${label}`), {
    selector: 'input'
  }) as HTMLInputElement;

const click = async (testId: string): Promise<void> => {
  await userEvent.click(await screen.findByTestId(testId));
};

const save = async (): Promise<void> => {
  const button = await screen.findByTestId(panelDataTestIds.save);

  await waitFor(() => expect(button).toBeEnabled());
  await userEvent.click(button);
};

export default () => {
  describe('Form: ', () => {
    it('creates an action access with some actions of a category', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.type(await getField(labelName), ' Night ');
      await userEvent.click(
        within(await getPanel()).getAllByLabelText(labelRules)[0]
      );
      await userEvent.click(await screen.findByText('Night shift'));
      await userEvent.keyboard('{Escape}');

      await click('action-category-global');
      expect(screen.getByText('2/2')).toBeVisible();
      await click('action-category-global');
      expect(screen.getByText('0/2')).toBeVisible();
      expect(screen.getByTestId('action-category-global')).not.toBeChecked();
      await click('action-category-global');
      await click('action-category-toggle-host');
      await click('action-host_comment');

      expect(screen.getByTestId('action-category-global')).toBeChecked();
      expect(screen.getByTestId('action-category-host')).not.toBeChecked();
      expect(screen.getByText('1/3')).toBeVisible();

      await save();

      const { request } = await waitForRequest('@createActionAccess');

      expect(request.body).toEqual({
        access_group_ids: [21],
        actions: ['top_counter', 'poller_listing', 'host_comment'],
        description: '',
        name: 'Night'
      });
      expect(await screen.findByText('Action access created')).toBeVisible();
    });

    it('edits an action access and keeps the actions it does not offer', async () => {
      await initializeListing();
      await openRow('Operators', 1);

      await click('action-category-toggle-global');
      await click('action-top_counter');
      await click('action-category-host');
      await save();

      const { request } = await waitForRequest('@patchActionAccess1');

      expect(request.body).toEqual({
        access_group_ids: [20],
        actions: [
          'host_checks',
          'host_comment',
          'host_acknowledgement',
          'host_schedule_downtime'
        ],
        description: 'Operators description',
        name: 'Operators'
      });
      expect(await screen.findByText('Action access updated')).toBeVisible();
    });

    it('searches an action', async () => {
      await initializeListing();
      await openCreationForm();

      const search = await screen.findByPlaceholderText(labelSearchAction);

      await userEvent.type(search, 'acknowledge');

      expect(screen.getByText('Acknowledge a host')).toBeVisible();
      expect(screen.queryByText('Add/Delete a comment for a host')).toBeNull();
      expect(screen.queryByTestId('action-category-global')).toBeNull();

      // the whole category, with the actions the search hides
      await click('action-category-host');
      expect(screen.getByText('3/3')).toBeVisible();

      await userEvent.type(search, 'nothing');

      expect(await screen.findByText(labelNoActionFound)).toBeVisible();
    });

    it('does not take a failure for an empty list', async () => {
      await initializeListing({ areActionsRefused: true });
      await openCreationForm();

      expect(await screen.findByText(labelActionsNotLoaded)).toBeVisible();
      expect(screen.queryByText(labelNoActionFound)).toBeNull();
    });

    it('requires a name only', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.type(await getField(labelDescription), 'x');
      await userEvent.click(await getField(labelName));
      await userEvent.tab();

      expect(await screen.findByText(labelRequired)).toBeVisible();
      expect(screen.getByTestId(panelDataTestIds.save)).toBeDisabled();
    });

    it('refuses the characters and the length the API refuses', async () => {
      await initializeListing();
      await openCreationForm();

      const name = await getField(labelName);

      for (const text of ['<b>', 'R&amp;D']) {
        await userEvent.clear(name);
        await userEvent.type(name, text);
        await userEvent.tab();
        expect(await screen.findByText(labelForbiddenCharacters)).toBeVisible();
      }

      await userEvent.clear(name);
      await userEvent.click(name);
      await userEvent.paste('n'.repeat(256));
      await userEvent.tab();
      expect(await screen.findByText(/255/)).toBeVisible();
      expect(screen.getByTestId(panelDataTestIds.save)).toBeDisabled();
    });

    it('tells a name already taken on its field', async () => {
      await initializeListing({ isNameTaken: true });
      await openCreationForm();

      await userEvent.type(await getField(labelName), 'Operators');
      await save();
      await waitForRequest('@createActionAccess');

      expect(await screen.findByText(labelAlreadyExists)).toBeVisible();
    });
  });
};
