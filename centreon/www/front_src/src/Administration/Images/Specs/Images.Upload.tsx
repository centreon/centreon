import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelBrowse,
  labelClearFinished,
  labelClose,
  labelCommentForAll,
  labelFolder,
  labelFolderExists,
  labelFolderName,
  labelNamePattern,
  labelNewFolderOption,
  labelOverwrite,
  labelReady,
  labelRefusedSize,
  labelRefusedType,
  labelReplaced,
  labelSkip,
  labelSkipped,
  labelUpload,
  labelUploaded,
  labelUploadImages,
  labelWaiting
} from '../translatedLabels';
import initialize, {
  createdFolderId,
  type InitializeProps,
  uploadConflictMessage,
  uploadRefusedMessage
} from './initialize';
import { readMultipart } from './utils';

const image = (name: string, size = 100): File =>
  new File([new Uint8Array(size)], name, { type: 'image/png' });

// The file picker takes any file: the page, not the browser, refuses those
// it cannot send, and says why.
const user = userEvent.setup({ applyAccept: false });

const panel = (): HTMLElement =>
  screen.getByRole('region', { name: labelUploadImages });

const fileRow = (name: string): HTMLElement =>
  within(panel()).getByRole('listitem', { name });

const openUploadPanel = async (
  props: InitializeProps = {}
): Promise<HTMLElement> => {
  initialize(props);
  await waitForRequest('@getImages');
  await waitForRequest('@getFolders');
  await screen.findByText('logo.png');

  await user.click(screen.getByRole('button', { name: labelUpload }));

  return screen.findByRole('region', { name: labelUploadImages });
};

const pickFolder = async (name: string): Promise<void> => {
  await user.click(within(panel()).getByLabelText(labelFolder));
  await user.click(await screen.findByRole('option', { name }));
};

const pickFiles = async (...files: Array<File>): Promise<void> => {
  await user.upload(within(panel()).getByLabelText(labelBrowse), files);
};

const uploadButton = (count: number): HTMLElement =>
  within(panel()).getByRole('button', { name: `Upload (${count})` });

const summary = async (text: string): Promise<void> => {
  await waitFor(
    () => {
      expect(within(panel()).getByRole('status')).toHaveTextContent(text);
    },
    { timeout: 5000 }
  );
};

const uploadedNames = (): Array<string> =>
  getRequestCalls('@uploadImage').map(
    ({ request }) => readMultipart(request.body).file
  );

export default () => {
  describe('Upload: ', () => {
    it('opens on the right, as a panel of the page', async () => {
      const uploadPanel = await openUploadPanel();

      expect(within(uploadPanel).getByText(labelUploadImages)).toBeVisible();
      expect(
        within(uploadPanel).getByRole('button', { name: labelBrowse })
      ).toBeVisible();
      // Nothing to upload yet.
      expect(uploadButton(0)).toBeDisabled();
    });

    it('takes several files at once, refusing those it cannot send with the reason', async () => {
      await openUploadPanel();
      await pickFolder('icons');

      await pickFiles(
        image('logo.png'),
        new File(['notes'], 'notes.txt', { type: 'text/plain' }),
        image('big.png', 2_000_001)
      );

      expect(within(fileRow('logo.png')).getByText(labelReady)).toBeVisible();
      expect(
        within(fileRow('notes.txt')).getByText(labelRefusedType)
      ).toBeVisible();
      expect(
        within(fileRow('big.png')).getByText(labelRefusedSize)
      ).toBeVisible();
      expect(within(fileRow('logo.png')).getByText(/100\sbyte/)).toBeVisible();
      expect(uploadButton(1)).toBeEnabled();
    });

    it('uploads each file to the folder picked, with the comment, then refreshes the listing and stays open', async () => {
      await openUploadPanel();
      await pickFolder('icons');
      await user.type(
        within(panel()).getByLabelText(labelCommentForAll),
        'Brand'
      );
      await pickFiles(image('a.png'), image('b.png'));

      const listingRequests = getRequestCalls('@getImages').length;
      await user.click(uploadButton(2));

      await waitForRequest('@uploadImage');
      await waitFor(() => {
        expect(getRequestCalls('@uploadImage')).toHaveLength(2);
      });
      const fields = readMultipart(
        getRequestCalls('@uploadImage')[0].request.body
      );
      expect(fields.folder_id).toBe('2');
      expect(fields.comment).toBe('Brand');
      expect(fields.overwrite).toBeUndefined();
      expect(uploadedNames().sort()).toEqual(['a.png', 'b.png']);

      await summary('2 uploaded, 0 replaced, 0 skipped, 0 failed');
      expect(within(fileRow('a.png')).getByText(labelUploaded)).toBeVisible();
      await waitFor(() => {
        expect(getRequestCalls('@getImages').length).toBeGreaterThan(
          listingRequests
        );
      });
      expect(panel()).toBeVisible();
    });

    it('shows how far each file has gone, three at a time', async () => {
      await openUploadPanel({ uploadDelay: 600 });
      await pickFolder('icons');
      await pickFiles(
        image('a.png'),
        image('b.png'),
        image('c.png'),
        image('d.png')
      );

      await user.click(uploadButton(4));

      await waitFor(() => {
        expect(within(panel()).getAllByRole('progressbar')).toHaveLength(3);
      });
      expect(
        within(panel()).getByRole('progressbar', { name: 'Uploading a.png' })
      ).toBeVisible();
      expect(within(fileRow('d.png')).getByText(labelWaiting)).toBeVisible();

      await summary('4 uploaded, 0 replaced, 0 skipped, 0 failed');
      expect(within(panel()).queryAllByRole('progressbar')).toHaveLength(0);
    });

    it('tells why the API refused a file', async () => {
      await openUploadPanel({ uploadFails: ['bad.png'] });
      await pickFolder('icons');
      await pickFiles(image('bad.png'), image('good.png'));

      await user.click(uploadButton(2));

      expect(
        await within(panel()).findByText(uploadRefusedMessage)
      ).toBeVisible();
      await summary('1 uploaded, 0 replaced, 0 skipped, 1 failed');
    });

    it('asks what to do with a file whose name is taken, overwriting or skipping it', async () => {
      await openUploadPanel({ uploadConflicts: ['a.png', 'b.png'] });
      await pickFolder('logos');
      await pickFiles(image('a.png'), image('b.png'), image('c.png'));

      await user.click(uploadButton(3));

      expect(
        await within(fileRow('a.png')).findByText(uploadConflictMessage)
      ).toBeVisible();
      expect(
        await within(fileRow('b.png')).findByText(uploadConflictMessage)
      ).toBeVisible();
      // The batch waits for the choices.
      expect(within(panel()).queryByRole('status')).not.toBeInTheDocument();

      await user.click(
        within(fileRow('a.png')).getByRole('button', { name: labelOverwrite })
      );

      await waitFor(() => {
        expect(getRequestCalls('@uploadImage')).toHaveLength(4);
      });
      const overwrites = getRequestCalls('@uploadImage')
        .map(({ request }) => readMultipart(request.body))
        .filter(({ overwrite }) => overwrite === 'true');
      expect(overwrites.map(({ file }) => file)).toEqual(['a.png']);
      expect(
        await within(fileRow('a.png')).findByText(labelReplaced)
      ).toBeVisible();

      await user.click(
        within(fileRow('b.png')).getByRole('button', { name: labelSkip })
      );

      expect(within(fileRow('b.png')).getByText(labelSkipped)).toBeVisible();
      await summary('1 uploaded, 1 replaced, 1 skipped, 0 failed');
      expect(getRequestCalls('@uploadImage')).toHaveLength(4);
    });

    it('overwrites every file whose name is taken at once', async () => {
      await openUploadPanel({ uploadConflicts: ['a.png', 'b.png'] });
      await pickFolder('logos');
      await pickFiles(image('a.png'), image('b.png'));

      await user.click(uploadButton(2));
      await user.click(
        await within(panel()).findByRole('button', {
          name: 'Overwrite all (2)'
        })
      );

      await summary('0 uploaded, 2 replaced, 0 skipped, 0 failed');
      expect(
        getRequestCalls('@uploadImage')
          .map(({ request }) => readMultipart(request.body).overwrite)
          .filter((overwrite) => overwrite === 'true')
      ).toHaveLength(2);
    });

    it('skips every file whose name is taken at once, and those found later in the batch', async () => {
      await openUploadPanel({
        uploadConflicts: ['a.png', 'b.png', 'c.png', 'd.png'],
        uploadDelay: 300
      });
      await pickFolder('logos');
      await pickFiles(
        image('a.png'),
        image('b.png'),
        image('c.png'),
        image('d.png')
      );

      await user.click(uploadButton(4));
      await user.click(
        await within(panel()).findByRole('button', { name: /^Skip all/ })
      );

      // The fourth file, sent once a slot freed, is skipped without asking.
      await summary('0 uploaded, 0 replaced, 4 skipped, 0 failed');
      expect(getRequestCalls('@uploadImage')).toHaveLength(4);
    });

    it('creates the new folder first, then uploads into it', async () => {
      await openUploadPanel();

      await user.click(
        within(panel()).getByRole('radio', { name: labelNewFolderOption })
      );
      await user.type(
        within(panel()).getByLabelText(labelFolderName),
        'new_folder'
      );
      await pickFiles(image('a.png'));
      await user.click(uploadButton(1));

      const { request } = await waitForRequest('@createFolder');
      expect(request.body).toEqual({ name: 'new_folder' });
      await waitForRequest('@uploadImage');
      expect(
        readMultipart(getRequestCalls('@uploadImage')[0].request.body).folder_id
      ).toBe(String(createdFolderId));
      await summary('1 uploaded, 0 replaced, 0 skipped, 0 failed');
    });

    it('checks the name of a new folder as it is typed, and says when it exists', async () => {
      await openUploadPanel({ folderConflict: true });

      await user.click(
        within(panel()).getByRole('radio', { name: labelNewFolderOption })
      );
      const name = within(panel()).getByLabelText(labelFolderName);
      await user.type(name, 'my folder');

      expect(await within(panel()).findByText(labelNamePattern)).toBeVisible();

      await user.clear(name);
      await user.type(name, 'logos');
      await pickFiles(image('a.png'));
      await user.click(uploadButton(1));

      await waitForRequest('@createFolder');
      expect(await within(panel()).findByText(labelFolderExists)).toBeVisible();
      expect(getRequestCalls('@uploadImage')).toHaveLength(0);
    });

    it('starts from the folder the listing shows', async () => {
      await openUploadPanel({ storedFilters: { folderId: 2 } });

      expect(within(panel()).getByLabelText(labelFolder)).toHaveValue('icons');
    });

    it('takes a file off the list, and clears the files done with', async () => {
      await openUploadPanel();
      await pickFolder('icons');
      await pickFiles(image('a.png'), image('b.png'));

      await user.click(
        within(fileRow('b.png')).getByRole('button', { name: 'Remove b.png' })
      );
      expect(
        within(panel()).queryByRole('listitem', { name: 'b.png' })
      ).not.toBeInTheDocument();

      await user.click(uploadButton(1));
      await summary('1 uploaded, 0 replaced, 0 skipped, 0 failed');

      await user.click(
        within(panel()).getByRole('button', { name: labelClearFinished })
      );
      expect(
        within(panel()).queryByRole('listitem', { name: 'a.png' })
      ).not.toBeInTheDocument();
    });

    it('goes on uploading when closed, and shows the files again when opened', async () => {
      await openUploadPanel({ uploadDelay: 800 });
      await pickFolder('icons');
      await pickFiles(image('a.png'));
      await user.click(uploadButton(1));

      await user.click(
        within(panel()).getByRole('button', { name: labelClose })
      );
      expect(
        screen.queryByRole('region', { name: labelUploadImages })
      ).not.toBeInTheDocument();

      await waitForRequest('@uploadImage');
      await user.click(screen.getByRole('button', { name: labelUpload }));

      expect(
        await within(
          await screen.findByRole('region', { name: labelUploadImages })
        ).findByText(labelUploaded)
      ).toBeVisible();
    });
  });
};
