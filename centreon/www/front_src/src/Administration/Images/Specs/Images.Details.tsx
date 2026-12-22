import { rs } from '@rstest/core';
import {
  getRequestCalls,
  interceptAPIRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { getImageEndpoint } from '../api/endpoints';
import {
  labelClose,
  labelComment,
  labelCopyUrl,
  labelDelete,
  labelDeleteImageTitle,
  labelDetailsReloadFailed,
  labelDiscard,
  labelDiscardChangesTitle,
  labelFolder,
  labelImageDeleted,
  labelImageDetails,
  labelImageNotFound,
  labelImageUpdated,
  labelKeepEditing,
  labelMove,
  labelMoveImage,
  labelName,
  labelNamePattern,
  labelNameTaken,
  labelNotUsed,
  labelRefresh,
  labelRequired,
  labelSave,
  labelTargetFolder,
  labelUpload,
  labelUploadImages,
  labelUrlCopied,
  labelUsage
} from '../translatedLabels';
import { panelWidthStorageKey } from '../utils';
import initialize, {
  type InitializeProps,
  missingFileMessage,
  movedMeanwhileMessage,
  unmovableImageMessage
} from './initialize';
import { darkLogoDetails, dragImageOnto, row, xssName } from './utils';

const panel = (): HTMLElement =>
  screen.getByRole('region', { name: labelImageDetails });

const openImage = async (
  fileName: string,
  props: InitializeProps = {}
): Promise<HTMLElement> => {
  initialize(props);
  await waitForRequest('@getImages');
  await waitForRequest('@getFolders');
  await screen.findByText(fileName);

  await userEvent.click(row(fileName));

  const details = await screen.findByRole('region', {
    name: labelImageDetails
  });
  await within(details).findByText(/^http/);

  return details;
};

const nameField = (): HTMLElement => within(panel()).getByLabelText(labelName);

export default () => {
  describe('Details: ', () => {
    it('shows the image large, with what is known of it', async () => {
      const details = await openImage('logo-dark.svg');

      await waitForRequest('@getImage11');
      expect(
        within(details).getByAltText('Preview of logo-dark.svg')
      ).toHaveAttribute(
        'src',
        // Changed with each version of the file.
        `/centreon/img/media/logos/logo-dark.svg?v=${encodeURIComponent(
          '2026-12-12T08:00:00+00:00'
        )}`
      );
      expect(within(details).getByText(/2\sMB/)).toBeVisible();
      // Read from the picture once drawn.
      expect(await within(details).findByText('48 × 24 px')).toBeVisible();
      expect(
        within(details).getByText(
          `${window.location.origin}/centreon/img/media/logos/logo-dark.svg`
        )
      ).toBeVisible();
      expect(within(details).getByText(labelNotUsed)).toBeVisible();
    });

    it('tells what shows the image, by kind', async () => {
      const details = await openImage('logo.png');

      const usages = within(details).getByRole('list', { name: labelUsage });
      expect(within(usages).getByText('Host icon: 2')).toBeVisible();
      expect(within(usages).getByText('Host group icon: 1')).toBeVisible();
      // A kind counting none is left out.
      expect(within(usages).getAllByRole('listitem')).toHaveLength(2);
    });

    it('copies the address of the image', async () => {
      const writeText = rs
        .spyOn(navigator.clipboard, 'writeText')
        .mockResolvedValue(undefined);
      const details = await openImage('logo-dark.svg');

      await userEvent.click(
        within(details).getByRole('button', { name: labelCopyUrl })
      );

      expect(writeText).toHaveBeenCalledWith(
        `${window.location.origin}/centreon/img/media/logos/logo-dark.svg`
      );
      expect(await screen.findByText(labelUrlCopied)).toBeVisible();
    });

    it('checks the name as it is typed', async () => {
      await openImage('logo-dark.svg');

      await userEvent.clear(nameField());
      expect(await within(panel()).findByText(labelRequired)).toBeVisible();

      await userEvent.type(nameField(), 'logo dark');
      expect(await within(panel()).findByText(labelNamePattern)).toBeVisible();
      expect(
        within(panel()).getByRole('button', { name: labelSave })
      ).toBeDisabled();
    });

    it('saves only what changed', async () => {
      await openImage('logo-dark.svg');

      expect(
        within(panel()).getByRole('button', { name: labelSave })
      ).toBeDisabled();

      await userEvent.clear(nameField());
      await userEvent.type(nameField(), 'logo-night');
      await userEvent.click(
        within(panel()).getByRole('button', { name: labelSave })
      );

      const { request } = await waitForRequest('@patchImage11');
      expect(request.body).toEqual({ name: 'logo-night' });
      expect(await screen.findByText(labelImageUpdated)).toBeVisible();
      // The image, the listing and the folders are loaded again.
      await waitForRequest('@getImage11');
      await waitForRequest('@getImages');
    });

    it('keeps the name of an image named before the rule while its comment changes', async () => {
      await openImage('server.gif');
      await waitForRequest('@getImage12');

      expect(nameField()).toHaveValue('server (v1.2)');
      expect(
        within(panel()).queryByText(labelNamePattern)
      ).not.toBeInTheDocument();

      await userEvent.type(within(panel()).getByLabelText(labelComment), ' v2');
      await userEvent.click(
        within(panel()).getByRole('button', { name: labelSave })
      );

      const { request } = await waitForRequest('@patchImage12');
      expect(request.body).toEqual({ comment: `${xssName} v2` });

      // Changed, the name follows the rule.
      await userEvent.type(nameField(), ' 2');
      expect(await within(panel()).findByText(labelNamePattern)).toBeVisible();
    });

    it('moves the image to another folder', async () => {
      await openImage('logo-dark.svg');

      await userEvent.click(within(panel()).getByLabelText(labelFolder));
      await userEvent.click(
        await screen.findByRole('option', { name: 'icons' })
      );
      await userEvent.click(
        within(panel()).getByRole('button', { name: labelSave })
      );

      const { request } = await waitForRequest('@patchImage11');
      expect(request.body).toEqual({ folder_id: 2 });
    });

    it('says on the field when the name is taken in the folder', async () => {
      await openImage('logo-dark.svg', { updateConflict: true });

      await userEvent.type(nameField(), '2');
      await userEvent.click(
        within(panel()).getByRole('button', { name: labelSave })
      );

      await waitForRequest('@patchImage11');
      expect(await within(panel()).findByText(labelNameTaken)).toBeVisible();
      expect(screen.queryByText(labelImageUpdated)).not.toBeInTheDocument();
    });

    it('tells in the words of the API that the image was moved meanwhile', async () => {
      await openImage('logo-dark.svg', { movedMeanwhile: [11] });

      await userEvent.type(
        within(panel()).getByLabelText(labelComment),
        'Night'
      );
      await userEvent.click(
        within(panel()).getByRole('button', { name: labelSave })
      );

      await waitForRequest('@patchImage11');
      expect(await screen.findByText(movedMeanwhileMessage)).toBeVisible();
      expect(
        within(panel()).queryByText(labelNameTaken)
      ).not.toBeInTheDocument();
      expect(screen.queryByText(labelImageUpdated)).not.toBeInTheDocument();
    });

    it('tells in the words of the API that the file of the image is gone', async () => {
      await openImage('logo-dark.svg', { missingFiles: [11] });

      await userEvent.type(nameField(), '2');
      await userEvent.click(
        within(panel()).getByRole('button', { name: labelSave })
      );

      await waitForRequest('@patchImage11');
      expect(await screen.findByText(missingFileMessage)).toBeVisible();
      expect(
        within(panel()).queryByText(labelNameTaken)
      ).not.toBeInTheDocument();
      expect(screen.queryByText(labelImageUpdated)).not.toBeInTheDocument();
    });

    it('tells in the words of the API why an image stored under a path cannot be renamed, and lets its comment change', async () => {
      await openImage('old/logo.png', { withPathNamedImage: true });
      await waitForRequest('@getImage14');

      await userEvent.clear(nameField());
      await userEvent.type(nameField(), 'logo_old');
      await userEvent.click(
        within(panel()).getByRole('button', { name: labelSave })
      );

      const { request: rename } = await waitForRequest('@patchImage14');
      expect(rename.body).toEqual({ name: 'logo_old' });
      expect(await screen.findByText(unmovableImageMessage)).toBeVisible();
      // Not a name taken: nothing said on the field.
      expect(
        within(panel()).queryByText(labelNameTaken)
      ).not.toBeInTheDocument();

      await userEvent.clear(nameField());
      await userEvent.type(nameField(), 'old/logo');
      await userEvent.type(
        within(panel()).getByLabelText(labelComment),
        'Kept for history'
      );
      await userEvent.click(
        within(panel()).getByRole('button', { name: labelSave })
      );

      const { request: comment } = await waitForRequest('@patchImage14');
      expect(comment.body).toEqual({ comment: 'Kept for history' });
      expect(await screen.findByText(labelImageUpdated)).toBeVisible();
    });

    it('shows Delete and Save on one line', async () => {
      await openImage('logo.png');

      const deletion = within(panel())
        .getByRole('button', { name: labelDelete })
        .getBoundingClientRect();
      const save = within(panel())
        .getByRole('button', { name: labelSave })
        .getBoundingClientRect();

      expect(deletion.top).toBeCloseTo(save.top, 0);
      expect(deletion.bottom).toBeCloseTo(save.bottom, 0);
      expect(deletion.right).toBeLessThan(save.left);
    });

    it('deletes the image once confirmed, warning of the objects that show it, then closes', async () => {
      await openImage('logo.png');

      await userEvent.click(
        within(panel()).getByRole('button', { name: labelDelete })
      );

      const dialog = await screen.findByRole('dialog');
      expect(within(dialog).getByText(labelDeleteImageTitle)).toBeVisible();
      expect(
        within(dialog).getByText(
          'Used by 3 objects, which will lose their icon.'
        )
      ).toBeVisible();

      await userEvent.click(
        within(dialog).getByRole('button', { name: labelDelete })
      );

      await waitForRequest('@deleteImage10');
      expect(await screen.findByText(labelImageDeleted)).toBeVisible();
      await waitFor(() => {
        expect(
          screen.queryByRole('region', { name: labelImageDetails })
        ).not.toBeInTheDocument();
      });
    });

    it('closes on Escape and with the close button', async () => {
      await openImage('logo-dark.svg');

      await userEvent.keyboard('{Escape}');
      await waitFor(() => {
        expect(
          screen.queryByRole('region', { name: labelImageDetails })
        ).not.toBeInTheDocument();
      });

      await userEvent.click(row('logo-dark.svg'));
      await userEvent.click(
        within(
          await screen.findByRole('region', { name: labelImageDetails })
        ).getByRole('button', { name: labelClose })
      );
      expect(
        screen.queryByRole('region', { name: labelImageDetails })
      ).not.toBeInTheDocument();
    });

    it('asks before closing on changes not saved', async () => {
      await openImage('logo-dark.svg');

      await userEvent.type(nameField(), '2');
      await userEvent.keyboard('{Escape}');

      const dialog = await screen.findByRole('dialog');
      expect(within(dialog).getByText(labelDiscardChangesTitle)).toBeVisible();

      await userEvent.click(
        within(dialog).getByRole('button', { name: labelKeepEditing })
      );
      // The page is hidden from assistive technologies while the dialog
      // closes.
      await waitFor(() => {
        expect(nameField()).toHaveValue('logo-dark2');
      });

      await userEvent.click(
        within(panel()).getByRole('button', { name: labelClose })
      );
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelDiscard
        })
      );

      await waitFor(() => {
        expect(
          screen.queryByRole('region', { name: labelImageDetails })
        ).not.toBeInTheDocument();
      });
    });

    it('asks before showing another image on changes not saved, then shows it', async () => {
      await openImage('logo-dark.svg');

      await userEvent.type(nameField(), '2');
      await userEvent.click(row('logo.png'));

      const dialog = await screen.findByRole('dialog');
      expect(within(dialog).getByText(labelDiscardChangesTitle)).toBeVisible();
      expect(getRequestCalls('@getImage10')).toHaveLength(0);

      await userEvent.click(
        within(dialog).getByRole('button', { name: labelDiscard })
      );

      await waitForRequest('@getImage10');
      expect(
        await screen.findByAltText('Preview of logo.png')
      ).toBeInTheDocument();
    });

    it('asks before opening the upload on changes not saved, and stays on them if asked', async () => {
      await openImage('logo-dark.svg');

      await userEvent.type(nameField(), '2');
      await userEvent.click(screen.getByRole('button', { name: labelUpload }));
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelKeepEditing
        })
      );

      await waitFor(() => {
        expect(nameField()).toHaveValue('logo-dark2');
      });

      await userEvent.click(screen.getByRole('button', { name: labelUpload }));
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelDiscard
        })
      );

      expect(
        await screen.findByRole('region', { name: labelUploadImages })
      ).toBeInTheDocument();
    });

    it('keeps the changes when the row of the image open is clicked again', async () => {
      await openImage('logo-dark.svg');

      await userEvent.type(nameField(), '2');
      await userEvent.click(row('logo-dark.svg'));

      expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
      expect(nameField()).toHaveValue('logo-dark2');
      expect(
        within(panel()).getByRole('button', { name: labelSave })
      ).toBeEnabled();
    });

    describe('changes not saved, while the open image changes elsewhere', () => {
      // The image as the API answers it once moved to the icons.
      const answerMovedImage = (): void => {
        interceptAPIRequest({
          alias: 'getMovedImage11',
          method: Method.GET,
          path: `**${getImageEndpoint({ id: 11 })}`,
          response: {
            ...darkLogoDetails,
            folder: { '@type': 'MediaImageFolderOutput', id: 2, name: 'icons' }
          }
        });
      };

      const expectChangesKept = async (): Promise<void> => {
        await waitForRequest('@getMovedImage11');
        await waitFor(() => {
          expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        });
        await waitFor(() => {
          expect(nameField()).toHaveValue('logo-dark2');
        });

        await userEvent.click(
          within(panel()).getByRole('button', { name: labelSave })
        );

        // The rename alone: the move made meanwhile stays.
        await waitFor(() => {
          const calls = getRequestCalls('@patchImage11');

          expect(calls[calls.length - 1].request.body).toEqual({
            name: 'logo-dark2'
          });
        });
      };

      it('keeps them when the image is moved from its row', async () => {
        await openImage('logo-dark.svg');
        await userEvent.type(nameField(), '2');
        answerMovedImage();

        await userEvent.click(
          within(row('logo-dark.svg')).getByRole('button', {
            name: labelMoveImage
          })
        );
        await userEvent.click(screen.getByLabelText(labelTargetFolder));
        await userEvent.click(
          await screen.findByRole('option', { name: 'icons' })
        );
        await userEvent.click(screen.getByRole('button', { name: labelMove }));

        const { request } = await waitForRequest('@patchImage11');
        expect(request.body).toEqual({ folder_id: 2 });
        await expectChangesKept();
      });

      it('keeps them when the image is dragged onto another folder', async () => {
        await openImage('logo-dark.svg');
        await userEvent.type(nameField(), '2');
        answerMovedImage();

        dragImageOnto('logo-dark.svg', '(1 image)');

        const { request } = await waitForRequest('@patchImage11');
        expect(request.body).toEqual({ folder_id: 2 });
        await expectChangesKept();
      });

      it('keeps them when the listing is narrowed to another folder', async () => {
        await openImage('logo-dark.svg');
        await userEvent.type(nameField(), '2');

        await userEvent.click(screen.getAllByLabelText(labelFolder)[0]);
        await userEvent.click(
          await screen.findByRole('option', { name: 'icons' })
        );

        await waitForRequest('@getImages');
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        expect(nameField()).toHaveValue('logo-dark2');
      });
    });

    it('shows another image when another row is clicked', async () => {
      await openImage('logo-dark.svg');

      await userEvent.click(row('logo.png'));

      await waitForRequest('@getImage10');
      expect(
        await within(panel()).findByRole('img', { name: 'Preview of logo.png' })
      ).toBeVisible();
    });

    it('opens an image from the keyboard, through its name', async () => {
      initialize();
      await screen.findByText('logo-dark.svg');

      const name = within(row('logo-dark.svg')).getByRole('button', {
        name: 'logo-dark.svg'
      });
      screen.getByLabelText('Select row 11').focus();
      await userEvent.tab();
      expect(name).toHaveFocus();

      await userEvent.keyboard('{Enter}');

      expect(
        await within(
          await screen.findByRole('region', { name: labelImageDetails })
        ).findByAltText('Preview of logo-dark.svg')
      ).toBeVisible();
    });

    it('says the image no longer exists once a reload answers 404, without a form', async () => {
      await openImage('logo-dark.svg');

      interceptAPIRequest({
        alias: 'getImage11Gone',
        method: Method.GET,
        path: `**${getImageEndpoint({ id: 11 })}`,
        response: { code: 404, message: 'Media not found' },
        statusCode: 404
      });
      await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

      await waitForRequest('@getImage11Gone');
      expect(
        await within(panel()).findByText(labelImageNotFound)
      ).toBeVisible();
      expect(
        within(panel()).queryByLabelText(labelName)
      ).not.toBeInTheDocument();
      expect(
        within(panel()).queryByRole('button', { name: labelDelete })
      ).not.toBeInTheDocument();
      expect(screen.queryByText('Media not found')).not.toBeInTheDocument();
    });

    it('warns that the image shown may be out of date when a reload fails', async () => {
      await openImage('logo-dark.svg');

      interceptAPIRequest({
        alias: 'getImage11Failed',
        method: Method.GET,
        path: `**${getImageEndpoint({ id: 11 })}`,
        response: { code: 500, message: 'Internal error' },
        statusCode: 500
      });
      await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

      await waitForRequest('@getImage11Failed');
      expect(
        await within(panel()).findByText(labelDetailsReloadFailed)
      ).toBeVisible();
      expect(nameField()).toHaveValue('logo-dark');
    });

    it('opens at the width it was left at, within 85 % of the window', async () => {
      await openImage('logo-dark.svg', { storedPanelWidth: 700 });

      expect(panel().getBoundingClientRect().width).toBeCloseTo(700, 0);
    });

    it('fits a width left wider than the window', async () => {
      await openImage('logo-dark.svg', { storedPanelWidth: 5000 });

      expect(panel().getBoundingClientRect().width).toBeCloseTo(
        Math.floor(window.innerWidth * 0.85),
        0
      );
    });

    it('is resized by dragging its edge, and remembers the width', async () => {
      await openImage('logo-dark.svg');

      expect(panel().getBoundingClientRect().width).toBeCloseTo(550, 0);

      // The edge of the shared panel has no role nor name: found by its class.
      const edge = panel().querySelector('[class*="dragger"]') as HTMLElement;
      fireEvent.mouseDown(edge);
      fireEvent.mouseMove(document, {
        clientX: document.body.clientWidth - 800
      });
      fireEvent.mouseUp(document);

      await waitFor(() => {
        expect(panel().getBoundingClientRect().width).toBeCloseTo(800, 0);
      });
      expect(localStorage.getItem(panelWidthStorageKey)).toBe('800');
      expect(getRequestCalls('@getImage11').length).toBeGreaterThan(0);
    });
  });
};
