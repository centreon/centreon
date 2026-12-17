import { rs } from '@rstest/core';
import {
  getRequestCalls,
  interceptAPIRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { foldersEndpoint } from '../api/endpoints';
import {
  labelBrowse,
  labelClearFinished,
  labelClose,
  labelCommentForAll,
  labelFileTooLargeForServer,
  labelFolder,
  labelFolderExists,
  labelFolderName,
  labelNamePattern,
  labelNameTaken,
  labelNewFolderOption,
  labelReady,
  labelRefusedSize,
  labelRefusedType,
  labelReplaced,
  labelServerUnreachable,
  labelSkipped,
  labelUnexpectedError,
  labelUpload,
  labelUploaded,
  labelUploadImages,
  labelWaiting
} from '../translatedLabels';
import initialize, {
  brokenLinkMessage,
  createdFolderId,
  type InitializeProps,
  releaseUploads,
  uploadRefusedMessage
} from './initialize';
import { foldersResponse, newFolderResponse, readMultipart } from './utils';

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

      await summary('Uploaded: 2, replaced: 0, skipped: 0, failed: 0');
      expect(within(fileRow('a.png')).getByText(labelUploaded)).toBeVisible();
      await waitFor(() => {
        expect(getRequestCalls('@getImages').length).toBeGreaterThan(
          listingRequests
        );
      });
      expect(panel()).toBeVisible();
    });

    it('shows how far each file has gone, three at a time', async () => {
      await openUploadPanel({ holdUploads: true });
      await pickFolder('icons');
      await pickFiles(
        image('a.png'),
        image('b.png'),
        image('c.png'),
        image('d.png')
      );

      await user.click(uploadButton(4));

      await waitFor(() => {
        expect(getRequestCalls('@uploadImage')).toHaveLength(3);
      });
      expect(within(panel()).getAllByRole('progressbar')).toHaveLength(3);
      expect(
        within(panel()).getByRole('progressbar', { name: 'Uploading a.png' })
      ).toBeVisible();
      expect(within(fileRow('d.png')).getByText(labelWaiting)).toBeVisible();

      // A slot freed, the fourth file goes.
      releaseUploads();
      await waitFor(() => {
        expect(getRequestCalls('@uploadImage')).toHaveLength(4);
      });
      releaseUploads();

      await summary('Uploaded: 4, replaced: 0, skipped: 0, failed: 0');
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
      await summary('Uploaded: 1, replaced: 0, skipped: 0, failed: 1');
      // Not a name taken: nothing to overwrite.
      expect(
        within(fileRow('bad.png')).queryByRole('button', {
          name: 'Overwrite bad.png'
        })
      ).not.toBeInTheDocument();
    });

    it('fails a file refused for a folder whose directory is a broken link, in the words of the API', async () => {
      await openUploadPanel({ brokenLinkFolder: 2 });
      await pickFolder('icons');
      await pickFiles(image('a.png'));

      await user.click(uploadButton(1));

      expect(
        await within(fileRow('a.png')).findByText(brokenLinkMessage)
      ).toBeVisible();
      await summary('Uploaded: 0, replaced: 0, skipped: 0, failed: 1');
      // Only a name taken asks for a decision.
      expect(
        within(fileRow('a.png')).queryByRole('button', {
          name: 'Overwrite a.png'
        })
      ).not.toBeInTheDocument();
    });

    it('fails a file whose upload throws, logging it, and starts the next one', async () => {
      const send = rs
        .spyOn(XMLHttpRequest.prototype, 'send')
        .mockImplementationOnce(() => {
          throw new Error('A bug');
        });
      const log = rs
        .spyOn(console, 'error')
        .mockImplementation(() => undefined);

      try {
        await openUploadPanel();
        await pickFolder('icons');
        await pickFiles(
          image('a.png'),
          image('b.png'),
          image('c.png'),
          image('d.png')
        );
        await user.click(uploadButton(4));

        expect(
          await within(fileRow('a.png')).findByText(labelUnexpectedError)
        ).toBeVisible();
        await summary('Uploaded: 3, replaced: 0, skipped: 0, failed: 1');
        expect(getRequestCalls('@uploadImage')).toHaveLength(3);
        expect(log).toHaveBeenCalledWith(new Error('A bug'));
      } finally {
        send.mockRestore();
        log.mockRestore();
      }
    });

    it('updates the folder counts even when closed before they reload', async () => {
      await openUploadPanel({ holdUploads: true });
      await pickFolder('icons');
      await pickFiles(image('a.png'));
      await user.click(uploadButton(1));
      await waitFor(() => {
        expect(getRequestCalls('@uploadImage')).toHaveLength(1);
      });

      interceptAPIRequest({
        alias: 'getFoldersAfterUpload',
        delay: 500,
        method: Method.GET,
        path: `**${foldersEndpoint}?**`,
        response: {
          ...foldersResponse,
          member: foldersResponse.member.map((member) =>
            (member as { name: string }).name === 'icons'
              ? { ...member, image_count: 5 }
              : member
          )
        }
      });
      releaseUploads();
      await waitFor(() => {
        expect(
          getRequestCalls('@getFoldersAfterUpload').length
        ).toBeGreaterThan(0);
      });
      await user.click(
        within(panel()).getByRole('button', { name: labelClose })
      );

      expect(
        await screen.findByText('(5 images)', {}, { timeout: 5000 })
      ).toBeVisible();
    });

    it('tells when the web server refuses a file as too large, in HTML', async () => {
      await openUploadPanel({ uploadTooLarge: ['huge.png'] });
      await pickFolder('icons');
      await pickFiles(image('huge.png'));

      await user.click(uploadButton(1));

      expect(
        await within(fileRow('huge.png')).findByText(labelFileTooLargeForServer)
      ).toBeVisible();
      await summary('Uploaded: 0, replaced: 0, skipped: 0, failed: 1');
    });

    it('tells when the server cannot be reached', async () => {
      await openUploadPanel({ uploadUnreachable: ['lost.png'] });
      await pickFolder('icons');
      await pickFiles(image('lost.png'));

      await user.click(uploadButton(1));

      expect(
        await within(fileRow('lost.png')).findByText(labelServerUnreachable)
      ).toBeVisible();
      await summary('Uploaded: 0, replaced: 0, skipped: 0, failed: 1');
    });

    it('keeps a file in conflict going to the folder of its own batch', async () => {
      await openUploadPanel({ uploadConflicts: ['a.png'] });
      await pickFolder('icons');
      await pickFiles(image('a.png'));
      await user.click(uploadButton(1));
      expect(
        await within(fileRow('a.png')).findByText(labelNameTaken)
      ).toBeVisible();

      // A second batch, to another folder, while the first one waits.
      await pickFolder('logos');
      await pickFiles(image('b.png'));
      await user.click(uploadButton(1));
      expect(
        await within(fileRow('b.png')).findByText(labelUploaded)
      ).toBeVisible();

      await user.click(
        within(fileRow('a.png')).getByRole('button', {
          name: 'Overwrite a.png'
        })
      );

      expect(
        await within(fileRow('a.png')).findByText(labelReplaced)
      ).toBeVisible();
      const sent = getRequestCalls('@uploadImage').map(({ request }) =>
        readMultipart(request.body)
      );
      expect(
        sent.map(({ file, folder_id, overwrite }) => [
          file,
          folder_id,
          overwrite
        ])
      ).toEqual([
        ['a.png', '2', undefined],
        ['b.png', '1', undefined],
        ['a.png', '2', 'true']
      ]);
    });

    it('keeps what was picked and typed when the first folder is created', async () => {
      await openUploadPanel({ noFolders: true });

      await user.type(
        within(panel()).getByLabelText(labelFolderName),
        'new_folder'
      );
      await user.type(
        within(panel()).getByLabelText(labelCommentForAll),
        'Brand'
      );
      // Once created, the folder is listed.
      interceptAPIRequest({
        alias: 'getFoldersAfterCreation',
        method: Method.GET,
        path: `**${foldersEndpoint}?**`,
        response: newFolderResponse
      });
      await pickFiles(image('a.png'));
      await user.click(uploadButton(1));

      await waitForRequest('@createFolder');
      await waitForRequest('@getFoldersAfterCreation');
      await summary('Uploaded: 1, replaced: 0, skipped: 0, failed: 0');
      expect(within(panel()).getByLabelText(labelFolder)).toHaveValue(
        'new_folder'
      );
      expect(within(panel()).getByLabelText(labelCommentForAll)).toHaveValue(
        'Brand'
      );
    });

    it('takes the focus when it opens, and gives it back when it closes', async () => {
      const uploadPanel = await openUploadPanel();

      await waitFor(() => {
        expect(uploadPanel).toHaveFocus();
      });

      await user.keyboard('{Escape}');

      await waitFor(() => {
        expect(screen.getByRole('button', { name: labelUpload })).toHaveFocus();
      });
    });

    it('asks what to do with a file whose name is taken, overwriting or skipping it', async () => {
      await openUploadPanel({ uploadConflicts: ['a.png', 'b.png'] });
      await pickFolder('logos');
      await pickFiles(image('a.png'), image('b.png'), image('c.png'));

      await user.click(uploadButton(3));

      expect(
        await within(fileRow('a.png')).findByText(labelNameTaken)
      ).toBeVisible();
      expect(
        await within(fileRow('b.png')).findByText(labelNameTaken)
      ).toBeVisible();
      // The batch waits for the choices.
      expect(within(panel()).getByRole('status')).toBeEmptyDOMElement();

      await user.click(
        within(fileRow('a.png')).getByRole('button', {
          name: 'Overwrite a.png'
        })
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
        within(fileRow('b.png')).getByRole('button', { name: 'Skip b.png' })
      );

      expect(within(fileRow('b.png')).getByText(labelSkipped)).toBeVisible();
      await summary('Uploaded: 1, replaced: 1, skipped: 1, failed: 0');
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

      await summary('Uploaded: 0, replaced: 2, skipped: 0, failed: 0');
      expect(
        getRequestCalls('@uploadImage')
          .map(({ request }) => readMultipart(request.body).overwrite)
          .filter((overwrite) => overwrite === 'true')
      ).toHaveLength(2);
    });

    it('skips every file whose name is taken at once, and those found later in the batch', async () => {
      await openUploadPanel({
        holdUploads: true,
        uploadConflicts: ['a.png', 'b.png', 'c.png', 'd.png']
      });
      await pickFolder('logos');
      await pickFiles(
        image('a.png'),
        image('b.png'),
        image('c.png'),
        image('d.png')
      );

      await user.click(uploadButton(4));
      await waitFor(() => {
        expect(getRequestCalls('@uploadImage')).toHaveLength(3);
      });
      releaseUploads();
      // The first three in conflict, the fourth on its way.
      await user.click(
        await within(panel()).findByRole('button', { name: 'Skip all (3)' })
      );
      await waitFor(() => {
        expect(getRequestCalls('@uploadImage')).toHaveLength(4);
      });
      releaseUploads();

      // The fourth file, found in conflict after the choice, is skipped
      // without asking.
      await summary('Uploaded: 0, replaced: 0, skipped: 4, failed: 0');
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
      await summary('Uploaded: 1, replaced: 0, skipped: 0, failed: 0');
    });

    it('checks the name of a new folder as it is typed, and says when it exists', async () => {
      await openUploadPanel({ folderRefusal: 'nameTaken' });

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
      await summary('Uploaded: 1, replaced: 0, skipped: 0, failed: 0');

      await user.click(
        within(panel()).getByRole('button', { name: labelClearFinished })
      );
      expect(
        within(panel()).queryByRole('listitem', { name: 'a.png' })
      ).not.toBeInTheDocument();
    });

    it('goes on uploading when closed, and shows the files again when opened', async () => {
      await openUploadPanel({ holdUploads: true });
      await pickFolder('icons');
      await pickFiles(image('a.png'));
      await user.click(uploadButton(1));
      await waitFor(() => {
        expect(getRequestCalls('@uploadImage')).toHaveLength(1);
      });

      await user.click(
        within(panel()).getByRole('button', { name: labelClose })
      );
      expect(
        screen.queryByRole('region', { name: labelUploadImages })
      ).not.toBeInTheDocument();

      releaseUploads();
      await waitForRequest('@uploadImage');
      await user.click(screen.getByRole('button', { name: labelUpload }));

      expect(
        await within(
          await screen.findByRole('region', { name: labelUploadImages })
        ).findByText(labelUploaded)
      ).toBeVisible();
    });

    it('counts on the upload button the files failed or in conflict while closed', async () => {
      await openUploadPanel({
        holdUploads: true,
        uploadConflicts: ['a.png'],
        uploadFails: ['b.png']
      });
      await pickFolder('icons');
      await pickFiles(image('a.png'), image('b.png'), image('c.png'));
      await user.click(uploadButton(3));
      await waitFor(() => {
        expect(getRequestCalls('@uploadImage')).toHaveLength(3);
      });

      await user.click(
        within(panel()).getByRole('button', { name: labelClose })
      );
      releaseUploads();

      const openButton = screen.getByRole('button', { name: labelUpload });
      await waitFor(() => {
        expect(openButton).toHaveAccessibleDescription(
          'Uploads waiting for your decision or failed: 2'
        );
      });

      await user.click(openButton);
      await screen.findByRole('region', { name: labelUploadImages });
      expect(openButton).not.toHaveAccessibleDescription();
    });
  });
};
