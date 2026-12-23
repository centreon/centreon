import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { panelDataTestIds } from '../../../Configuration/ConfigurationBase/Panel/dataTestIds';
import { labelAlreadyExists } from '../../../Configuration/ConfigurationBase/translatedLabels';
import {
  labelAlias,
  labelForbiddenCharacters,
  labelMainMenu,
  labelName,
  labelNoPageFound,
  labelPagesNotLoaded,
  labelReadOnly,
  labelRequired,
  labelRules,
  labelSearchPage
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
    it('creates a menu access: a page opens the menus above it', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.type(await getField(labelName), ' Night ');
      await userEvent.click(
        within(await getPanel()).getAllByLabelText(labelRules)[0]
      );
      await userEvent.click(await screen.findByText('Night shift'));
      await userEvent.keyboard('{Escape}');

      expect(screen.queryByText('Hosts')).toBeNull();
      await click('page-toggle-100');
      await click('page-toggle-110');
      await click('page-right-111-read_only');

      expect(screen.getByTestId('page-right-100')).toBeChecked();
      expect(screen.getByTestId('page-right-110')).toBeChecked();
      expect(screen.getByTestId('page-right-112')).not.toBeChecked();
      expect(screen.getByText('2/3')).toBeVisible();

      await save();

      const { request } = await waitForRequest('@createMenuAccess');

      expect(request.body).toEqual({
        access_group_ids: [21],
        alias: '',
        comment: '',
        name: 'Night',
        pages: [
          { id: 100, right: 'read_write' },
          { id: 110, right: 'read_write' },
          { id: 111, right: 'read_only' }
        ]
      });
      expect(await screen.findByText('Menu access created')).toBeVisible();
    });

    it('edits a menu access and keeps the pages it does not show', async () => {
      await initializeListing();
      await openRow('Operators', 1);

      expect(
        await screen.findByText(
          'Pages also open, which this platform does not show: 1'
        )
      ).toBeVisible();

      await click('page-right-200');
      await click('page-toggle-100');
      await click('page-right-110');
      await save();

      const { request } = await waitForRequest('@patchMenuAccess1');

      expect(request.body).toEqual({
        access_group_ids: [20],
        alias: 'Operators alias',
        comment: 'Around the clock',
        name: 'Operators',
        pages: [
          { id: 99, right: 'read_write' },
          { id: 100, right: 'read_write' },
          { id: 200, right: 'read_write' },
          { id: 210, right: 'read_write' }
        ]
      });
      expect(await screen.findByText('Menu access updated')).toBeVisible();
    });

    it('searches a page, and still applies a change to those it hides', async () => {
      await initializeListing();
      await openCreationForm();

      const search = await screen.findByPlaceholderText(labelSearchPage);

      expect(screen.queryByText(/does not show/)).toBeNull();

      await userEvent.type(search, 'templates');

      expect(screen.getByText('Host templates')).toBeVisible();
      expect(screen.queryByText('Host groups')).toBeNull();
      expect(screen.queryByText('Reporting')).toBeNull();

      // both pages of the menu, though one is hidden
      expect(screen.getByText('0/2')).toBeVisible();

      await click('page-right-110');
      await userEvent.clear(search);
      await click('page-toggle-100');
      await click('page-toggle-110');

      expect(screen.getByTestId('page-right-112')).toBeChecked();

      await userEvent.type(search, 'nothing');

      expect(await screen.findByText(labelNoPageFound)).toBeVisible();
    });

    it('tells a page others opened to read only, and the sections of a menu', async () => {
      await initializeListing();
      await openRow('Operators', 1);

      await click('page-toggle-100');
      await click('page-toggle-110');

      const page = screen.getByTestId('page-right-112').closest('li');

      expect(
        within(page as HTMLElement).getByText(labelReadOnly)
      ).toBeVisible();
      expect(screen.getByText(labelMainMenu)).toBeVisible();
      expect(screen.getByText('Groups')).toBeVisible();
      expect(
        screen.getByRole('button', { name: 'Collapse Hosts' })
      ).toBeVisible();
    });

    it('does not take a failure for an empty menu', async () => {
      await initializeListing({ arePagesRefused: true });
      await openCreationForm();

      expect(await screen.findByText(labelPagesNotLoaded)).toBeVisible();
      expect(screen.queryByText(labelNoPageFound)).toBeNull();
    });

    it('requires a name only', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.type(await getField(labelAlias), 'x');
      await userEvent.click(await getField(labelName));
      await userEvent.tab();

      expect(await screen.findByText(labelRequired)).toBeVisible();
      expect(screen.getByTestId(panelDataTestIds.save)).toBeDisabled();
    });

    it('refuses the characters and the length the API refuses', async () => {
      await initializeListing();
      await openCreationForm();

      const name = await getField(labelName);

      await userEvent.type(name, 'R&D');
      await userEvent.tab();
      await waitFor(() =>
        expect(screen.queryByText(labelForbiddenCharacters)).toBeNull()
      );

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
      await waitForRequest('@createMenuAccess');

      expect(await screen.findByText(labelAlreadyExists)).toBeVisible();
    });
  });
};
