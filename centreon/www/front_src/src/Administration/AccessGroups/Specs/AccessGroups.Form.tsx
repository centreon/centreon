import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { panelDataTestIds } from '../../../Configuration/ConfigurationBase/Panel/dataTestIds';
import { labelAlreadyExists } from '../../../Configuration/ConfigurationBase/translatedLabels';
import {
  labelAdministratorsHelper,
  labelAlias,
  labelAuthorizations,
  labelContacts,
  labelForbiddenCharacters,
  labelGeneralInformation,
  labelMembers,
  labelName,
  labelRequired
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

const save = async (): Promise<void> => {
  const button = await screen.findByTestId(panelDataTestIds.save);

  await waitFor(() => expect(button).toBeEnabled());
  await userEvent.click(button);
};

export default () => {
  describe('Form: ', () => {
    it('creates a group with a contact', async () => {
      await initializeListing();
      await openCreationForm();

      [labelGeneralInformation, labelMembers, labelAuthorizations].forEach(
        (label) => {
          expect(screen.getByText(label)).toBeVisible();
        }
      );

      await userEvent.type(await getField(labelName), ' Day shift ');
      await userEvent.type(await getField(labelAlias), 'Days');
      await userEvent.click(
        within(await getPanel()).getAllByLabelText(labelContacts)[0]
      );
      await userEvent.click(await screen.findByText('Sam'));
      await userEvent.keyboard('{Escape}');
      await save();

      const { request } = await waitForRequest('@createAccessGroup');

      expect(request.body).toEqual({
        action_access_ids: [],
        alias: 'Days',
        contact_group_ids: [],
        contact_ids: [12],
        menu_access_ids: [],
        name: 'Day shift',
        resource_access_ids: []
      });
      expect(await screen.findByText('Access rule created')).toBeVisible();
    });

    it('tells a name already taken on its field', async () => {
      await initializeListing({ isNameTaken: true });
      await openCreationForm();

      await userEvent.type(await getField(labelName), 'Operators');
      await userEvent.type(await getField(labelAlias), 'Again');
      await save();

      await waitForRequest('@createAccessGroup');

      expect(await screen.findByText(labelAlreadyExists)).toBeVisible();
    });

    it('requires a name the API accepts', async () => {
      await initializeListing();
      await openCreationForm();

      const name = await getField(labelName);

      await userEvent.type(name, '<b>');
      await userEvent.tab();
      expect(await screen.findByText(labelForbiddenCharacters)).toBeVisible();

      await userEvent.clear(name);
      await userEvent.type(name, 'R&D');
      await waitFor(() =>
        expect(screen.queryByText(labelForbiddenCharacters)).toBeNull()
      );

      await userEvent.clear(name);
      await userEvent.type(name, 'R&amp;D');
      expect(await screen.findByText(labelForbiddenCharacters)).toBeVisible();

      await userEvent.clear(name);
      await userEvent.tab();
      // The alias, left empty too, says the same.
      expect((await screen.findAllByText(labelRequired))[0]).toBeVisible();
      expect(screen.getByTestId(panelDataTestIds.save)).toBeDisabled();
    });

    it('edits a group and keeps every link it has, administrators included', async () => {
      await initializeListing();
      await openRow('Operators', 1);

      // An administrator is told apart, and why the link has no effect.
      expect(await screen.findByText('Root (administrator)')).toBeVisible();
      expect(screen.getByText('Jane')).toBeVisible();
      expect(screen.getByText(labelAdministratorsHelper)).toBeVisible();

      const alias = await getField(labelAlias);

      await userEvent.clear(alias);
      await userEvent.type(alias, 'Around the clock');
      await save();

      const { request } = await waitForRequest('@patchAccessGroup1');

      expect(request.body).toEqual({
        action_access_ids: [40],
        alias: 'Around the clock',
        contact_group_ids: [20],
        contact_ids: [10, 11],
        menu_access_ids: [30],
        name: 'Operators',
        resource_access_ids: [50]
      });
      expect(await screen.findByText('Access rule updated')).toBeVisible();
    });
  });
};
