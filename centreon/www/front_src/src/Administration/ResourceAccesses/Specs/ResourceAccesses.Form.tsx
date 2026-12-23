import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { panelDataTestIds } from '../../../Configuration/ConfigurationBase/Panel/dataTestIds';
import { labelAlreadyExists } from '../../../Configuration/ConfigurationBase/translatedLabels';
import {
  labelAllHostGroups,
  labelAllHosts,
  labelAllImageFolders,
  labelDescription,
  labelExcludedHosts,
  labelForbiddenCharacters,
  labelHostCategories,
  labelHostGroups,
  labelHosts,
  labelImageFolders,
  labelMetaServices,
  labelName,
  labelPollers,
  labelRequired,
  labelRules,
  labelServiceCategories,
  labelServiceGroups
} from '../translatedLabels';
import {
  getPanel,
  initializeListing,
  openCreationForm,
  openRow
} from './initialize';
import { targets } from './utils';

const getField = async (label: string): Promise<HTMLInputElement> =>
  within(await getPanel()).getByLabelText(new RegExp(`^${label}`), {
    selector: 'input'
  }) as HTMLInputElement;

const getSwitch = (name: string): HTMLElement =>
  screen.getByRole('checkbox', { name });

const choose = async (label: string, option: string): Promise<void> => {
  await userEvent.click(
    within(await getPanel()).getByRole('combobox', { name: label })
  );
  await userEvent.click(await screen.findByText(option));
  await userEvent.keyboard('{Escape}');
};

const emptyPayload = {
  access_group_ids: [],
  all_host_groups: false,
  all_hosts: false,
  all_image_folders: true,
  all_service_groups: false,
  comment: '',
  description: '',
  excluded_host_ids: [],
  host_category_ids: [],
  host_group_ids: [],
  host_ids: [],
  image_folder_ids: [],
  meta_service_ids: [],
  poller_ids: [],
  service_category_ids: [],
  service_group_ids: []
};

const save = async (): Promise<void> => {
  const button = await screen.findByTestId(panelDataTestIds.save);

  await waitFor(() => expect(button).toBeEnabled());
  await userEvent.click(button);
};

export default () => {
  describe('Form: ', () => {
    it('creates a resource access with a host and all the image folders', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.type(await getField(labelName), ' Night ');
      await choose(labelRules, 'Night shift');
      await choose(labelHosts, 'srv-web');
      await userEvent.click(getSwitch(labelAllHostGroups));

      expect(getSwitch(labelAllImageFolders)).toBeChecked();
      expect(
        within(await getPanel()).queryByTestId(
          'resource-access-form-hostGroups'
        )
      ).toBeNull();

      await save();

      const { request } = await waitForRequest('@createResourceAccess');

      expect(request.body).toEqual({
        ...emptyPayload,
        access_group_ids: [21],
        all_host_groups: true,
        host_ids: [30],
        name: 'Night'
      });
      expect(await screen.findByText('Resource access created')).toBeVisible();
    });

    it('edits a resource access: some hosts instead of all', async () => {
      await initializeListing();
      await openRow('Operators', 1);

      await screen.findByText('Linux');
      await userEvent.click(getSwitch(labelAllHosts));
      await choose(labelHosts, 'srv-web');
      await save();

      const { request } = await waitForRequest('@patchResourceAccess1');

      expect(request.body).toEqual({
        ...emptyPayload,
        access_group_ids: [20],
        comment: 'Around the clock',
        description: 'Operators description',
        excluded_host_ids: [31],
        host_category_ids: [60],
        host_group_ids: [40],
        host_ids: [30],
        meta_service_ids: [70],
        name: 'Operators',
        poller_ids: [50],
        service_category_ids: [80],
        service_group_ids: [90]
      });
      expect(await screen.findByText('Resource access updated')).toBeVisible();
    });

    it('offers in each selector the targets of its type', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.type(await getField(labelName), 'Night');
      await userEvent.click(getSwitch(labelAllImageFolders));
      await choose(labelExcludedHosts, 'srv-web');
      await choose(labelHostGroups, targets.host_groups.name);
      await choose(labelServiceGroups, targets.service_groups.name);
      await choose(labelMetaServices, targets.meta_services.name);
      await choose(labelPollers, targets.pollers.name);
      await choose(labelHostCategories, targets.host_categories.name);
      await choose(labelServiceCategories, targets.service_categories.name);
      await choose(labelImageFolders, targets.image_folders.name);
      await save();

      const { request } = await waitForRequest('@createResourceAccess');

      expect(request.body).toEqual({
        ...emptyPayload,
        all_image_folders: false,
        excluded_host_ids: [30],
        host_category_ids: [104],
        host_group_ids: [100],
        image_folder_ids: [105],
        meta_service_ids: [102],
        name: 'Night',
        poller_ids: [103],
        service_category_ids: [106],
        service_group_ids: [101]
      });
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
      await waitForRequest('@createResourceAccess');

      expect(await screen.findByText(labelAlreadyExists)).toBeVisible();
    });
  });
};
