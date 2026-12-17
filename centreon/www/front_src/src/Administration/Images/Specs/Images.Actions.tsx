import { rs } from '@rstest/core';
import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelDelete,
  labelDeleteImage,
  labelDeleteImagesTitle,
  labelDeleteImageTitle,
  labelImageDeleted,
  labelImageMoved,
  labelImagesDeleted,
  labelImagesMoved,
  labelMove,
  labelMoveImage,
  labelServerUnreachable,
  labelTargetFolder,
  labelUnexpectedError
} from '../translatedLabels';
import initialize, {
  brokenLinkMessage,
  deleteRefusedMessage,
  type InitializeProps,
  imageNameTakenMessage,
  moveRefusedMessage,
  releaseDeletes
} from './initialize';
import { dragImageOnto, fireDrag, folderRow, row } from './utils';

const initializeListing = async (
  props: InitializeProps = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getImages');
  await screen.findByText('logo.png');
  await screen.findByRole('rowheader', { name: /^empty/ });
};

const select = async (...ids: Array<number>): Promise<void> => {
  for (const id of ids) {
    await userEvent.click(screen.getByLabelText(`Select row ${id}`));
  }
};

const pickTargetFolder = async (name: string): Promise<void> => {
  await userEvent.click(screen.getByLabelText(labelTargetFolder));
  await userEvent.click(await screen.findByRole('option', { name }));
};

export default () => {
  describe('Selection and actions: ', () => {
    it('offers to delete or move the images selected, and only those', async () => {
      await initializeListing();

      expect(
        screen.queryByRole('button', { name: /^Delete \(/ })
      ).not.toBeInTheDocument();

      await select(10, 12);

      expect(screen.getByRole('button', { name: 'Delete (2)' })).toBeVisible();
      expect(screen.getByRole('button', { name: 'Move (2)' })).toBeVisible();
    });

    it('does not select the folders when every row is selected', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText('Select all'));

      expect(
        await screen.findByRole('button', { name: 'Delete (3)' })
      ).toBeVisible();
    });

    it('deletes the selected images, one request each, once confirmed, warning of the objects that show them', async () => {
      await initializeListing();
      await select(10, 12);

      await userEvent.click(screen.getByRole('button', { name: 'Delete (2)' }));

      const dialog = await screen.findByRole('dialog');
      expect(
        within(dialog).getByText(
          labelDeleteImagesTitle.replace('{{count}}', '2')
        )
      ).toBeVisible();
      expect(
        within(dialog).getByText(
          'Used by 4 objects, which will lose their icon.'
        )
      ).toBeVisible();

      await userEvent.click(
        within(dialog).getByRole('button', { name: labelDelete })
      );

      await waitForRequest('@deleteImage10');
      await waitForRequest('@deleteImage12');
      expect(getRequestCalls('@deleteImage11')).toHaveLength(0);
      expect(await screen.findByText(labelImagesDeleted)).toBeVisible();
      // The listing and the folders are loaded again.
      await waitForRequest('@getImages');
      await waitForRequest('@getFolders');
      await waitFor(() => {
        expect(
          screen.queryByRole('button', { name: /^Delete \(/ })
        ).not.toBeInTheDocument();
      });
    });

    it('tells which part of a selection could not be deleted, and keeps it selected', async () => {
      await initializeListing({ deleteFails: [12] });
      await select(10, 12);

      await userEvent.click(screen.getByRole('button', { name: 'Delete (2)' }));
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelDelete
        })
      );

      expect(
        await screen.findByText(
          `1 of the 2 images could not be deleted: ${deleteRefusedMessage}`
        )
      ).toBeVisible();
      expect(
        await screen.findByRole('button', { name: 'Delete (1)' })
      ).toBeVisible();
    });

    it('tells when none of a selection could be deleted', async () => {
      await initializeListing({ deleteFails: [10, 12] });
      await select(10, 12);

      await userEvent.click(screen.getByRole('button', { name: 'Delete (2)' }));
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelDelete
        })
      );

      expect(
        await screen.findByText(
          `None of the 2 images could be deleted: ${deleteRefusedMessage}`
        )
      ).toBeVisible();
    });

    it('counts an image deleted meanwhile by someone else as deleted', async () => {
      await initializeListing({ deleteGone: [12] });
      await select(10, 12);

      await userEvent.click(screen.getByRole('button', { name: 'Delete (2)' }));
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelDelete
        })
      );

      await waitForRequest('@deleteImage12');
      expect(await screen.findByText(labelImagesDeleted)).toBeVisible();
      await waitFor(() => {
        expect(
          screen.queryByRole('button', { name: /^Delete \(/ })
        ).not.toBeInTheDocument();
      });
    });

    it('says the server could not be reached when a deletion gets no answer', async () => {
      await initializeListing({ deleteUnreachable: [11] });

      await userEvent.click(
        within(row('logo-dark.svg')).getByRole('button', {
          name: labelDeleteImage
        })
      );
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelDelete
        })
      );

      expect(await screen.findByText(labelServerUnreachable)).toBeVisible();
      expect(screen.queryByText(labelImageDeleted)).not.toBeInTheDocument();
    });

    it('keeps the deletion waiting until every request of the selection is answered', async () => {
      await initializeListing({ holdDeletes: true });
      await select(10, 12);

      await userEvent.click(screen.getByRole('button', { name: 'Delete (2)' }));
      const dialog = await screen.findByRole('dialog');
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelDelete })
      );

      await waitFor(() => {
        expect(getRequestCalls('@deleteImage10')).toHaveLength(1);
      });
      await waitFor(() => {
        expect(getRequestCalls('@deleteImage12')).toHaveLength(1);
      });
      // The last request sent is answered first.
      releaseDeletes([12]);
      await waitForRequest('@deleteImage12');

      expect(
        within(dialog).getByRole('button', { name: labelDelete })
      ).toBeDisabled();
      expect(screen.queryByText(labelImagesDeleted)).not.toBeInTheDocument();

      releaseDeletes([10]);
      expect(await screen.findByText(labelImagesDeleted)).toBeVisible();
    });

    it('tells of a request that throws as an unexpected error, logs it, and still refreshes', async () => {
      const bug = new Error('A bug');
      const nativeFetch = window.fetch.bind(window);
      const fetch = rs
        .spyOn(window, 'fetch')
        .mockImplementation((input, init) => {
          if (
            init?.method === 'DELETE' &&
            String(input).endsWith('/administration/images/11')
          ) {
            throw bug;
          }

          return nativeFetch(input, init);
        });
      const log = rs
        .spyOn(console, 'error')
        .mockImplementation(() => undefined);

      try {
        await initializeListing();
        await userEvent.click(
          within(row('logo-dark.svg')).getByRole('button', {
            name: labelDeleteImage
          })
        );
        const listingRequests = getRequestCalls('@getImages').length;
        await userEvent.click(
          within(await screen.findByRole('dialog')).getByRole('button', {
            name: labelDelete
          })
        );

        expect(await screen.findByText(labelUnexpectedError)).toBeVisible();
        expect(log).toHaveBeenCalledWith(bug);
        await waitFor(() => {
          expect(getRequestCalls('@getImages').length).toBeGreaterThan(
            listingRequests
          );
        });
      } finally {
        fetch.mockRestore();
        log.mockRestore();
      }
    });

    it('deletes one image from its row, naming it', async () => {
      await initializeListing();

      await userEvent.click(
        within(row('logo-dark.svg')).getByRole('button', {
          name: labelDeleteImage
        })
      );

      const dialog = await screen.findByRole('dialog');
      expect(within(dialog).getByText(labelDeleteImageTitle)).toBeVisible();
      expect(
        within(dialog).getByText('logo-dark.svg will be deleted.')
      ).toBeVisible();
      // Shown nowhere: nothing to warn of.
      expect(within(dialog).queryByText(/lose/)).not.toBeInTheDocument();

      await userEvent.click(
        within(dialog).getByRole('button', { name: labelDelete })
      );

      await waitForRequest('@deleteImage11');
      expect(await screen.findByText(labelImageDeleted)).toBeVisible();
    });

    it('moves the selected images to the folder picked, keeping their id', async () => {
      await initializeListing();
      await select(10, 12);

      await userEvent.click(screen.getByRole('button', { name: 'Move (2)' }));
      await screen.findByRole('dialog');
      await pickTargetFolder('empty');
      await userEvent.click(screen.getByRole('button', { name: labelMove }));

      const { request: first } = await waitForRequest('@patchImage10');
      const { request: second } = await waitForRequest('@patchImage12');
      expect(first.body).toEqual({ folder_id: 3 });
      expect(second.body).toEqual({ folder_id: 3 });
      expect(await screen.findByText(labelImagesMoved)).toBeVisible();
    });

    it('tells which part of a selection could not be moved', async () => {
      await initializeListing({ moveFails: [12] });
      await select(10, 12);

      await userEvent.click(screen.getByRole('button', { name: 'Move (2)' }));
      await screen.findByRole('dialog');
      await pickTargetFolder('empty');
      await userEvent.click(screen.getByRole('button', { name: labelMove }));

      expect(
        await screen.findByText(
          `1 of the 2 images could not be moved: ${moveRefusedMessage}`
        )
      ).toBeVisible();
    });

    it('says the server could not be reached when the moves get no answer', async () => {
      await initializeListing({ moveUnreachable: [10, 12] });
      await select(10, 12);

      await userEvent.click(screen.getByRole('button', { name: 'Move (2)' }));
      await screen.findByRole('dialog');
      await pickTargetFolder('empty');
      await userEvent.click(screen.getByRole('button', { name: labelMove }));

      expect(
        await screen.findByText(
          `None of the 2 images could be moved: ${labelServerUnreachable}`
        )
      ).toBeVisible();
    });

    it('tells in the words of the API that the target folder is a broken link', async () => {
      await initializeListing({ brokenLinkFolder: 3 });

      await userEvent.click(
        within(row('server.gif')).getByRole('button', { name: labelMoveImage })
      );
      await screen.findByRole('dialog');
      await pickTargetFolder('empty');
      await userEvent.click(screen.getByRole('button', { name: labelMove }));

      await waitForRequest('@patchImage12');
      expect(await screen.findByText(brokenLinkMessage)).toBeVisible();
      expect(screen.queryByText(labelImageMoved)).not.toBeInTheDocument();
    });

    it('tells once for a selection that the target folder is a broken link', async () => {
      await initializeListing({ brokenLinkFolder: 3 });
      await select(10, 12);

      await userEvent.click(screen.getByRole('button', { name: 'Move (2)' }));
      await screen.findByRole('dialog');
      await pickTargetFolder('empty');
      await userEvent.click(screen.getByRole('button', { name: labelMove }));

      expect(
        await screen.findByText(
          `None of the 2 images could be moved: ${brokenLinkMessage}`
        )
      ).toBeVisible();
    });

    it('tells why each image of a selection could not be moved', async () => {
      await initializeListing({ moveConflicts: [12], moveFails: [10] });
      await select(10, 11, 12);

      await userEvent.click(screen.getByRole('button', { name: 'Move (3)' }));
      await screen.findByRole('dialog');
      await pickTargetFolder('empty');
      await userEvent.click(screen.getByRole('button', { name: labelMove }));

      // The reasons in the order of the listing: server.gif, then logo.png.
      expect(
        await screen.findByText(
          `2 of the 3 images could not be moved: ${imageNameTakenMessage}; ${moveRefusedMessage}`
        )
      ).toBeVisible();
    });

    it('moves one image from its row, not offering its own folder', async () => {
      await initializeListing();

      await userEvent.click(
        within(row('server.gif')).getByRole('button', { name: labelMoveImage })
      );
      await screen.findByRole('dialog');
      await userEvent.click(screen.getByLabelText(labelTargetFolder));

      expect(
        await screen.findByRole('option', { name: 'logos' })
      ).toBeVisible();
      expect(
        screen.queryByRole('option', { name: 'icons' })
      ).not.toBeInTheDocument();

      await userEvent.click(screen.getByRole('option', { name: 'logos' }));
      await userEvent.click(screen.getByRole('button', { name: labelMove }));

      const { request } = await waitForRequest('@patchImage12');
      expect(request.body).toEqual({ folder_id: 1 });
      expect(await screen.findByText(labelImageMoved)).toBeVisible();
    });

    it('moves an image dragged onto another folder', async () => {
      await initializeListing();

      dragImageOnto('server.gif', '(2 images)');

      const { request } = await waitForRequest('@patchImage12');
      expect(request.body).toEqual({ folder_id: 1 });
      expect(await screen.findByText(labelImageMoved)).toBeVisible();
    });

    it('marks the folder an image is dragged over', async () => {
      await initializeListing();

      const target = within(folderRow('empty')).getByText('empty');
      fireDrag('dragStart', screen.getByText('server.gif'));
      fireDrag('dragOver', target);

      await waitFor(() => {
        expect(
          folderRow('empty').querySelector('[data-drop-target="true"]')
        ).not.toBeNull();
      });
      expect(
        folderRow('icons').querySelector('[data-drop-target="true"]')
      ).toBeNull();

      fireDrag('dragLeave', target);
      fireDrag('dragEnd', screen.getByText('server.gif'));
    });

    it('moves nothing when an image is dropped on its own folder', async () => {
      await initializeListing();

      dragImageOnto('logo.png', '(2 images)');

      // A drop elsewhere afterwards is the only move sent.
      dragImageOnto('server.gif', '(2 images)');
      await waitForRequest('@patchImage12');
      expect(getRequestCalls('@patchImage10')).toHaveLength(0);
    });
  });
};
