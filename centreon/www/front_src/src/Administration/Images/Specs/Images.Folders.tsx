import {
  getRequestCalls,
  interceptAPIRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { synchronizationEndpoint } from '../api/endpoints';
import {
  labelCancel,
  labelClose,
  labelComment,
  labelCreate,
  labelDelete,
  labelDeleteEmptyFolderConfirmation,
  labelDeleteFolder,
  labelEditFolderTitle,
  labelFolderCreated,
  labelFolderDeleted,
  labelFolderExists,
  labelFolderName,
  labelFolderNameReserved,
  labelFolderUpdated,
  labelImageDetails,
  labelNamePattern,
  labelNewFolder,
  labelNewFolderTitle,
  labelRenameFolder,
  labelSave,
  labelSkippedFiles,
  labelSkipReasons,
  labelSynchronizationDone,
  labelSynchronizationResultTitle,
  labelSynchronize,
  labelSynchronizeTitle
} from '../translatedLabels';
import initialize, {
  folderOnDiskMessage,
  type InitializeProps,
  missingDirectoryMessage,
  sharedDirectoryMessage,
  syncRefusedMessage
} from './initialize';
import { folderRow, row, synchronizationResponse } from './utils';

const initializeListing = async (
  props: InitializeProps = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getImages');
  await screen.findByText('logo.png');
  await screen.findByRole('rowheader', { name: /^empty/ });
};

const openNewFolder = async (
  props: InitializeProps = {}
): Promise<HTMLElement> => {
  await initializeListing(props);
  await userEvent.click(screen.getByRole('button', { name: labelNewFolder }));

  const dialog = await screen.findByRole('dialog');
  expect(within(dialog).getByText(labelNewFolderTitle)).toBeVisible();

  return dialog;
};

const openFolderAction = async (
  folder: string,
  action: string
): Promise<void> => {
  await userEvent.click(
    within(folderRow(folder)).getByRole('button', {
      name: `Actions on folder ${folder}`
    })
  );
  await userEvent.click(await screen.findByRole('menuitem', { name: action }));
};

export default () => {
  describe('Folders: ', () => {
    it('checks the name of a new folder as it is typed', async () => {
      const dialog = await openNewFolder();
      const name = within(dialog).getByLabelText(labelFolderName);
      const create = within(dialog).getByRole('button', { name: labelCreate });

      expect(create).toBeDisabled();

      await userEvent.type(name, 'my logos');
      expect(await within(dialog).findByText(labelNamePattern)).toBeVisible();
      expect(create).toBeDisabled();

      await userEvent.clear(name);
      await userEvent.type(name, 'dashboards');
      expect(
        await within(dialog).findByText(labelFolderNameReserved)
      ).toBeVisible();

      await userEvent.clear(name);
      await userEvent.type(name, 'my_logos');
      await waitFor(() => {
        expect(create).toBeEnabled();
      });
    });

    it('creates a folder with its comment', async () => {
      const dialog = await openNewFolder();

      await userEvent.type(
        within(dialog).getByLabelText(labelFolderName),
        'brand'
      );
      await userEvent.type(
        within(dialog).getByLabelText(labelComment),
        'Brand assets'
      );
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelCreate })
      );

      const { request } = await waitForRequest('@createFolder');
      expect(request.body).toEqual({ comment: 'Brand assets', name: 'brand' });
      expect(await screen.findByText(labelFolderCreated)).toBeVisible();
      await waitForRequest('@getFolders');
      await waitFor(() => {
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
      });
    });

    it('says on the field when a folder of that name exists', async () => {
      const dialog = await openNewFolder({ folderRefusal: 'nameTaken' });

      await userEvent.type(
        within(dialog).getByLabelText(labelFolderName),
        'logos'
      );
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelCreate })
      );

      await waitForRequest('@createFolder');
      expect(await within(dialog).findByText(labelFolderExists)).toBeVisible();
    });

    it('closes the form without sending anything when cancelled', async () => {
      const dialog = await openNewFolder();

      await userEvent.type(
        within(dialog).getByLabelText(labelFolderName),
        'brand'
      );
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelCancel })
      );

      await waitFor(() => {
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
      });
      expect(getRequestCalls('@createFolder')).toHaveLength(0);
    });

    it('says on the field when a directory of that name is already on the disk', async () => {
      const dialog = await openNewFolder({ folderRefusal: 'onDisk' });

      await userEvent.type(
        within(dialog).getByLabelText(labelFolderName),
        'brand'
      );
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelCreate })
      );

      await waitForRequest('@createFolder');
      expect(
        await within(dialog).findByText(folderOnDiskMessage)
      ).toBeVisible();
    });

    it('says on the field when a folder is renamed to a name taken', async () => {
      await initializeListing({ folderRefusal: 'nameTaken' });
      await openFolderAction('icons', labelRenameFolder);

      const dialog = await screen.findByRole('dialog');
      const name = within(dialog).getByLabelText(labelFolderName);
      await userEvent.clear(name);
      await userEvent.type(name, 'logos');
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelSave })
      );

      await waitForRequest('@patchFolder2');
      expect(await within(dialog).findByText(labelFolderExists)).toBeVisible();
    });

    it('tells in the words of the API why a folder sharing its directory cannot be renamed', async () => {
      await initializeListing({ folderRefusal: 'sharedDirectory' });
      await openFolderAction('icons', labelRenameFolder);

      const dialog = await screen.findByRole('dialog');
      const name = within(dialog).getByLabelText(labelFolderName);
      await userEvent.clear(name);
      await userEvent.type(name, 'pictures');
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelSave })
      );

      await waitForRequest('@patchFolder2');
      expect(await screen.findByText(sharedDirectoryMessage)).toBeVisible();
      expect(
        within(dialog).queryByText(labelFolderExists)
      ).not.toBeInTheDocument();
    });

    it('tells in the words of the API that the directory of a folder is gone', async () => {
      await initializeListing({ folderRefusal: 'missingDirectory' });
      await openFolderAction('icons', labelRenameFolder);

      const dialog = await screen.findByRole('dialog');
      const name = within(dialog).getByLabelText(labelFolderName);
      await userEvent.clear(name);
      await userEvent.type(name, 'pictures');
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelSave })
      );

      await waitForRequest('@patchFolder2');
      expect(await screen.findByText(missingDirectoryMessage)).toBeVisible();
      expect(
        within(dialog).queryByText(labelFolderExists)
      ).not.toBeInTheDocument();
    });

    it('keeps the deletion open with the reason of a refusal', async () => {
      await initializeListing({ deleteFolderConflict: true });
      await openFolderAction('icons', labelDeleteFolder);

      const dialog = await screen.findByRole('dialog');
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelDelete })
      );

      await waitForRequest('@deleteFolder2');
      expect(
        await within(dialog).findByText(sharedDirectoryMessage)
      ).toBeVisible();
      expect(screen.getByRole('dialog')).toBeVisible();
      expect(screen.queryByText(labelFolderDeleted)).not.toBeInTheDocument();
    });

    it('does not show the refusal of a folder in the deletion of another', async () => {
      await initializeListing({ deleteFolderConflict: true });
      await openFolderAction('icons', labelDeleteFolder);
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelDelete
        })
      );
      expect(await screen.findByText(sharedDirectoryMessage)).toBeVisible();

      await userEvent.click(
        within(screen.getByRole('dialog')).getByRole('button', {
          name: labelCancel
        })
      );
      await waitFor(() => {
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
      });
      await openFolderAction('empty', labelDeleteFolder);

      const dialog = await screen.findByRole('dialog');
      expect(within(dialog).getByText('Delete folder empty?')).toBeVisible();
      expect(
        within(dialog).queryByText(sharedDirectoryMessage)
      ).not.toBeInTheDocument();
    });

    it('renames a folder and changes its comment', async () => {
      await initializeListing();
      await openFolderAction('logos', labelRenameFolder);

      const dialog = await screen.findByRole('dialog');
      expect(within(dialog).getByText(labelEditFolderTitle)).toBeVisible();
      const name = within(dialog).getByLabelText(labelFolderName);
      expect(name).toHaveValue('logos');
      expect(within(dialog).getByLabelText(labelComment)).toHaveValue(
        'Brand logos'
      );

      await userEvent.clear(name);
      await userEvent.type(name, 'brand');
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelSave })
      );

      const { request } = await waitForRequest('@patchFolder1');
      expect(request.body).toEqual({ name: 'brand' });
      expect(await screen.findByText(labelFolderUpdated)).toBeVisible();
    });

    it('deletes a folder with its images once confirmed, telling how many and what shows them', async () => {
      await initializeListing();
      await openFolderAction('logos', labelDeleteFolder);

      const dialog = await screen.findByRole('dialog');
      expect(within(dialog).getByText('Delete folder logos?')).toBeVisible();
      expect(
        within(dialog).getByText('The folder and its 2 images will be deleted.')
      ).toBeVisible();
      expect(
        within(dialog).getByText(
          'Used by 3 objects, which will lose their icon.'
        )
      ).toBeVisible();

      await userEvent.click(
        within(dialog).getByRole('button', { name: labelDelete })
      );

      await waitForRequest('@deleteFolder1');
      expect(await screen.findByText(labelFolderDeleted)).toBeVisible();
    });

    it('closes the image shown in the panel when its folder is deleted', async () => {
      await initializeListing();
      await userEvent.click(row('logo.png'));
      await waitForRequest('@getImage10');
      await screen.findByRole('region', { name: labelImageDetails });

      await openFolderAction('logos', labelDeleteFolder);
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelDelete
        })
      );

      await waitForRequest('@deleteFolder1');
      await waitFor(() => {
        expect(
          screen.queryByRole('region', { name: labelImageDetails })
        ).not.toBeInTheDocument();
      });
    });

    it('keeps the image shown in the panel when another folder is deleted', async () => {
      await initializeListing();
      await userEvent.click(row('logo.png'));
      await waitForRequest('@getImage10');
      await screen.findByRole('region', { name: labelImageDetails });

      await openFolderAction('empty', labelDeleteFolder);
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelDelete
        })
      );

      await waitForRequest('@deleteFolder3');
      expect(
        await screen.findByRole('region', { name: labelImageDetails })
      ).toBeInTheDocument();
    });

    it('deletes an empty folder, saying it is empty', async () => {
      await initializeListing();
      await openFolderAction('empty', labelDeleteFolder);

      const dialog = await screen.findByRole('dialog');
      expect(
        within(dialog).getByText(labelDeleteEmptyFolderConfirmation)
      ).toBeVisible();
      expect(within(dialog).queryByText(/lose/)).not.toBeInTheDocument();

      await userEvent.click(
        within(dialog).getByRole('button', { name: labelDelete })
      );

      await waitForRequest('@deleteFolder3');
    });
  });

  describe('Synchronization: ', () => {
    it('scans the image folders once confirmed, then tells what changed', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByRole('button', { name: labelSynchronize })
      );

      const dialog = await screen.findByRole('dialog');
      expect(within(dialog).getByText(labelSynchronizeTitle)).toBeVisible();
      expect(getRequestCalls('@synchronize')).toHaveLength(0);

      const listingRequests = getRequestCalls('@getImages').length;
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelSynchronize })
      );

      await waitForRequest('@synchronize');
      const message = await screen.findByText(
        labelSynchronizationDone
          .replace('{{foldersAdded}}', '2')
          .replace('{{imagesAdded}}', '5')
          .replace('{{imagesRemoved}}', '3')
          .replace('{{filesSkipped}}', '7')
      );
      expect(message).toBeVisible();
      // A file skipped stays on the server unlisted: a warning, not a success.
      expect(
        within(message.closest('[role="alert"]') as HTMLElement).getByTestId(
          'ReportProblemOutlinedIcon'
        )
      ).toBeInTheDocument();
      await waitFor(() => {
        expect(getRequestCalls('@getImages').length).toBeGreaterThan(
          listingRequests
        );
      });
    });

    it('tells why files were skipped, and lists those the API names', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByRole('button', { name: labelSynchronize })
      );
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelSynchronize
        })
      );

      const dialog = (
        await screen.findByText(labelSynchronizationResultTitle)
      ).closest('[role="dialog"]') as HTMLElement;
      expect(
        within(dialog).getByText(
          'Files left on the server without being listed: 7'
        )
      ).toBeVisible();

      // Only the reasons that skipped files, in the user's words.
      const reasons = within(
        within(dialog).getByRole('list', { name: labelSkipReasons })
      )
        .getAllByRole('listitem')
        .map(({ textContent }) => textContent);
      expect(reasons).toEqual([
        'Content not a valid image: 5',
        'File name not supported: 1',
        'Folder name not supported: 1'
      ]);

      // Every file the API listed, then the count of those it did not.
      const files = within(
        within(dialog).getByRole('list', { name: labelSkippedFiles })
      )
        .getAllByRole('listitem')
        .map(({ textContent }) => textContent);
      expect(files).toEqual([
        'bad name/logo.png: Folder name not supported',
        'logos/notes.txt: File name not supported',
        'logos/shell.png: Content not a valid image',
        'logos/shell2.png: Content not a valid image',
        'logos/shell3.png: Content not a valid image',
        'logos/shell4.png: Content not a valid image'
      ]);
      expect(within(dialog).getByText('And 1 more')).toBeVisible();

      await userEvent.click(
        within(dialog).getByRole('button', { name: labelClose })
      );
      await waitFor(() => {
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
      });

      // Opened again, it asks before scanning again.
      await userEvent.click(
        screen.getByRole('button', { name: labelSynchronize })
      );
      expect(
        within(await screen.findByRole('dialog')).getByText(
          labelSynchronizeTitle
        )
      ).toBeVisible();
    });

    it('stays open while the scan runs, so that what it skipped can show', async () => {
      await initializeListing();
      interceptAPIRequest({
        alias: 'synchronizeSlowly',
        delay: 500,
        method: Method.POST,
        path: `**${synchronizationEndpoint}`,
        response: synchronizationResponse
      });

      await userEvent.click(
        screen.getByRole('button', { name: labelSynchronize })
      );
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelSynchronize
        })
      );
      await waitFor(() => {
        expect(getRequestCalls('@synchronizeSlowly')).toHaveLength(1);
      });
      await userEvent.keyboard('{Escape}');

      expect(
        await screen.findByText(labelSynchronizationResultTitle)
      ).toBeVisible();
    });

    it('tells of a synchronization skipping no file as a success', async () => {
      await initializeListing({ syncSkipsNothing: true });

      await userEvent.click(
        screen.getByRole('button', { name: labelSynchronize })
      );
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelSynchronize
        })
      );

      const message = await screen.findByText(/^Synchronization done/);
      expect(message).toHaveTextContent('files skipped: 0');
      expect(
        within(message.closest('[role="alert"]') as HTMLElement).getByTestId(
          'SuccessOutlinedIcon'
        )
      ).toBeInTheDocument();
    });

    it('tells why the synchronization failed, and still refreshes the listing', async () => {
      await initializeListing({ syncFails: true });

      await userEvent.click(
        screen.getByRole('button', { name: labelSynchronize })
      );
      const listingRequests = getRequestCalls('@getImages').length;
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelSynchronize
        })
      );

      await waitForRequest('@synchronize');
      expect(await screen.findByText(syncRefusedMessage)).toBeVisible();
      expect(
        screen.queryByText(/^Synchronization done/)
      ).not.toBeInTheDocument();
      await waitFor(() => {
        expect(getRequestCalls('@getImages').length).toBeGreaterThan(
          listingRequests
        );
      });
    });

    it('does not scan anything when cancelled', async () => {
      await initializeListing();

      await userEvent.click(
        screen.getByRole('button', { name: labelSynchronize })
      );
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelCancel
        })
      );

      await waitFor(() => {
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
      });
      expect(getRequestCalls('@synchronize')).toHaveLength(0);
    });
  });
};
