import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelComment,
  labelDelete,
  labelDeleteImage,
  labelImageDetails,
  labelMoveImage,
  labelName,
  labelNewFolder,
  labelNoImage,
  labelSave,
  labelSynchronize,
  labelUpload,
  labelUploadImages
} from '../translatedLabels';
import initialize, { type InitializeProps } from './initialize';
import { folderRow, row } from './utils';

const initializeListing = async (props: InitializeProps): Promise<void> => {
  initialize(props);

  await waitForRequest('@getImages');
  await screen.findByText('logo.png');
  await screen.findByRole('rowheader', { name: /^empty/ });
};

export default () => {
  describe('Permissions: ', () => {
    it('offers no write to a user with the page in read-only mode', async () => {
      await initializeListing({ canWrite: false, isFolderAdmin: true });

      [labelUpload, labelNewFolder, labelSynchronize].forEach((name) => {
        expect(screen.queryByRole('button', { name })).not.toBeInTheDocument();
      });
      expect(screen.queryAllByLabelText(labelMoveImage)).toHaveLength(0);
      expect(screen.queryAllByLabelText(labelDeleteImage)).toHaveLength(0);
      expect(
        within(folderRow('logos')).queryByRole('button')
      ).not.toBeInTheDocument();

      await userEvent.click(screen.getByLabelText('Select row 10'));
      expect(
        screen.queryByRole('button', { name: /^Delete \(/ })
      ).not.toBeInTheDocument();
    });

    it('shows a read-only user an image without a way to change it', async () => {
      await initializeListing({ canWrite: false });

      await userEvent.click(row('logo.png'));

      const details = await screen.findByRole('region', {
        name: labelImageDetails
      });
      expect(await within(details).findByText('Main logo')).toBeVisible();
      expect(within(details).getByText(labelComment)).toBeVisible();
      expect(
        within(details).queryByLabelText(labelName)
      ).not.toBeInTheDocument();
      expect(
        within(details).queryByRole('button', { name: labelSave })
      ).not.toBeInTheDocument();
      expect(
        within(details).queryByRole('button', { name: labelDelete })
      ).not.toBeInTheDocument();
    });

    it('does not let a read-only user drag an image', async () => {
      await initializeListing({ canWrite: false });

      expect(
        screen.getByText('logo.png').closest('[draggable="true"]')
      ).toBeNull();
      expect(row('logo.png').querySelector('img')).not.toHaveAttribute(
        'draggable'
      );
    });

    it('lets a user who may write drag an image by its name', async () => {
      await initializeListing({ canWrite: true });

      expect(
        screen.getByText('logo.png').closest('[draggable="true"]')
      ).not.toBeNull();
    });

    it('does not offer to upload a first image to a read-only user', async () => {
      initialize({ canWrite: false, isEmpty: true });

      expect(await screen.findByText(labelNoImage)).toBeVisible();
      expect(
        screen.queryByRole('button', { name: 'create' })
      ).not.toBeInTheDocument();
    });

    it('leaves the folders and the synchronization to those who keep the folders', async () => {
      await initializeListing({ isFolderAdmin: false });

      expect(screen.getByRole('button', { name: labelUpload })).toBeVisible();
      expect(
        screen.queryByRole('button', { name: labelNewFolder })
      ).not.toBeInTheDocument();
      expect(
        screen.queryByRole('button', { name: labelSynchronize })
      ).not.toBeInTheDocument();
      expect(
        within(folderRow('logos')).queryByRole('button', {
          name: 'Actions on folder logos'
        })
      ).not.toBeInTheDocument();
      // Images are still moved and deleted.
      expect(
        within(row('logo.png')).getByLabelText(labelMoveImage)
      ).toBeVisible();
    });

    it('does not offer to upload into a new folder to those who cannot create one', async () => {
      await initializeListing({ isFolderAdmin: false });

      await userEvent.click(screen.getByRole('button', { name: labelUpload }));

      const uploadPanel = await screen.findByRole('region', {
        name: labelUploadImages
      });
      expect(within(uploadPanel).queryByRole('radio')).not.toBeInTheDocument();
    });
  });
};
