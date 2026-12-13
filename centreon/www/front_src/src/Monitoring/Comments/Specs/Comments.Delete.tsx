import {
  getRequestCalls,
  interceptRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { HttpResponse } from 'msw';

import { labelCancel } from '../../shared/translatedLabels';
import { getCommentEndpoint } from '../api/endpoints';
import {
  labelDelete,
  labelDeleteComment,
  labelDeleteCommentTitle,
  labelDeleteSelection,
  labelDeletionRequested
} from '../translatedLabels';
import initialize, {
  deleteForbiddenMessage,
  deleteRefusedMessage
} from './initialize';

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getComments');
  await screen.findByText('Disk replaced');
};

const row = (text: string): HTMLElement =>
  screen.getByText(text).closest('[role="row"]') as HTMLElement;

// Every row has its own delete button, all named alike: found in the row.
const deleteButtonOf = (text: string): HTMLElement =>
  within(row(text)).getByRole('button', { name: labelDeleteComment });

const selectionButtonName = (count: number): string =>
  labelDeleteSelection.replace('{{count}}', String(count));

export default () => {
  describe('Delete: ', () => {
    it('deletes a comment once confirmed, naming its resource', async () => {
      await initializeListing();

      await userEvent.click(deleteButtonOf('Disk replaced'));

      expect(
        await screen.findByText(labelDeleteCommentTitle)
      ).toBeInTheDocument();
      expect(
        screen.getByText('The comment on web-01 will be deleted.')
      ).toBeInTheDocument();

      await userEvent.click(screen.getByRole('button', { name: labelDelete }));

      await waitForRequest('@deleteComment1');
      expect(
        await screen.findByText(labelDeletionRequested)
      ).toBeInTheDocument();
      // The listing is asked again, the deletion being applied asynchronously.
      await waitForRequest('@getComments');
    });

    it('deletes the selected comments, one request each', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText('Select row 1'));
      await userEvent.click(screen.getByLabelText('Select row 2'));
      await userEvent.click(
        screen.getByRole('button', { name: selectionButtonName(2) })
      );

      expect(await screen.findByText('Delete 2 comments?')).toBeInTheDocument();
      await userEvent.click(screen.getByRole('button', { name: labelDelete }));

      await waitForRequest('@deleteComment1');
      await waitForRequest('@deleteComment2');
      expect(
        await screen.findByText(labelDeletionRequested)
      ).toBeInTheDocument();
    });

    it('keeps the dialog away from a cancelled deletion', async () => {
      await initializeListing();

      await userEvent.click(deleteButtonOf('Disk replaced'));
      await userEvent.click(
        await screen.findByRole('button', { name: labelCancel })
      );

      await waitFor(() => {
        expect(
          screen.queryByText(labelDeleteCommentTitle)
        ).not.toBeInTheDocument();
      });
    });
    it('reports the deletions that failed out of a selection, and keeps them selected', async () => {
      await initializeListing({ deleteFails: [2] });

      await userEvent.click(screen.getByLabelText('Select row 1'));
      await userEvent.click(screen.getByLabelText('Select row 2'));
      await userEvent.click(
        screen.getByRole('button', { name: selectionButtonName(2) })
      );
      await userEvent.click(
        await screen.findByRole('button', { name: labelDelete })
      );

      await waitForRequest('@deleteComment1');
      await waitForRequest('@deleteComment2');
      expect(
        await screen.findByText(
          `1 of the 2 comments could not be deleted: ${deleteRefusedMessage}`
        )
      ).toBeInTheDocument();
      expect(
        screen.queryByText(labelDeletionRequested)
      ).not.toBeInTheDocument();
      // The failed one can be tried again.
      expect(
        await screen.findByRole('button', { name: selectionButtonName(1) })
      ).toBeInTheDocument();
      await waitForRequest('@getComments');
    });

    it('reports the reason of a refused deletion', async () => {
      await initializeListing({ deleteFails: [1] });

      await userEvent.click(deleteButtonOf('Disk replaced'));
      await userEvent.click(
        await screen.findByRole('button', { name: labelDelete })
      );

      await waitForRequest('@deleteComment1');
      expect(await screen.findByText(deleteRefusedMessage)).toBeInTheDocument();
      expect(
        screen.queryByText(labelDeletionRequested)
      ).not.toBeInTheDocument();
    });

    it('deletes only the selected comments the user may delete', async () => {
      await initializeListing({ canCommentServices: false });

      await userEvent.click(screen.getByLabelText('Select row 1'));
      await userEvent.click(screen.getByLabelText('Select row 2'));
      await userEvent.click(
        screen.getByRole('button', { name: selectionButtonName(1) })
      );

      expect(
        await screen.findByText(labelDeleteCommentTitle)
      ).toBeInTheDocument();
      await userEvent.click(screen.getByRole('button', { name: labelDelete }));

      await waitForRequest('@deleteComment1');
      expect(
        await screen.findByText(labelDeletionRequested)
      ).toBeInTheDocument();
      expect(getRequestCalls('@deleteComment2')).toHaveLength(0);
    });
    it('reports a selection none of which could be deleted, and keeps it selected', async () => {
      await initializeListing({ deleteFails: [1, 2] });

      await userEvent.click(screen.getByLabelText('Select row 1'));
      await userEvent.click(screen.getByLabelText('Select row 2'));
      await userEvent.click(
        screen.getByRole('button', { name: selectionButtonName(2) })
      );
      await userEvent.click(
        await screen.findByRole('button', { name: labelDelete })
      );

      expect(
        await screen.findByText(
          `None of the 2 comments could be deleted: ${deleteRefusedMessage}`
        )
      ).toBeInTheDocument();
      expect(
        await screen.findByRole('button', { name: selectionButtonName(2) })
      ).toBeInTheDocument();
    });

    it('takes a comment already gone as deleted', async () => {
      await initializeListing({ deleteGone: [1] });

      await userEvent.click(deleteButtonOf('Disk replaced'));
      await userEvent.click(
        await screen.findByRole('button', { name: labelDelete })
      );

      await waitForRequest('@deleteComment1');
      expect(
        await screen.findByText(labelDeletionRequested)
      ).toBeInTheDocument();
    });

    it('keeps the other selected comments when one is deleted from its row', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText('Select row 2'));
      await userEvent.click(deleteButtonOf('Disk replaced'));
      await userEvent.click(
        await screen.findByRole('button', { name: labelDelete })
      );

      await waitForRequest('@deleteComment1');
      expect(
        await screen.findByText(labelDeletionRequested)
      ).toBeInTheDocument();
      // Found once the dialog is gone: until then it hides the page.
      expect(
        await screen.findByRole('button', { name: selectionButtonName(1) })
      ).toBeInTheDocument();
    });
    it('cannot be closed while a deletion is under way', async () => {
      await initializeListing();

      let answer = (): void => undefined;
      const answered = new Promise<void>((resolve) => {
        answer = resolve;
      });
      interceptRequest(
        Method.DELETE,
        `**${getCommentEndpoint({ id: 1 })}`,
        async () => {
          await answered;

          return new HttpResponse(null, { status: 202 });
        },
        'slowDeleteComment1'
      );

      await userEvent.click(deleteButtonOf('Disk replaced'));
      await userEvent.click(
        await screen.findByRole('button', { name: labelDelete })
      );

      const dialog = screen.getByRole('dialog');
      await waitFor(() => {
        expect(
          within(dialog).getByRole('button', { name: labelCancel })
        ).toBeDisabled();
      });
      expect(
        within(dialog).queryByRole('button', { name: 'close' })
      ).not.toBeInTheDocument();

      // The backdrop is the presentation layer around the dialog.
      const backdrop = dialog.closest('[role="presentation"]') as HTMLElement;
      // The disabled button lost the focus: the dialog takes it back, so that
      // Escape reaches it.
      await waitFor(() => {
        expect(backdrop).toContainElement(
          document.activeElement as HTMLElement
        );
      });

      // A dialog asked to close fades out at once: still visible means it
      // stayed open.
      await userEvent.keyboard('{Escape}');
      expect(dialog).toBeVisible();

      await userEvent.click(backdrop);
      expect(dialog).toBeVisible();

      answer();

      await waitForRequest('@slowDeleteComment1');
      await waitFor(() => {
        expect(
          screen.queryByText(labelDeleteCommentTitle)
        ).not.toBeInTheDocument();
      });
      expect(
        await screen.findByText(labelDeletionRequested)
      ).toBeInTheDocument();
    });

    it('keeps the dialog busy until every deletion of the selection is answered, and keeps the rows ticked meanwhile', async () => {
      await initializeListing();

      // The first request answers last: the dialog must wait for it too.
      let answerFirst = (): void => undefined;
      const firstAnswered = new Promise<void>((resolve) => {
        answerFirst = resolve;
      });
      interceptRequest(
        Method.DELETE,
        `**${getCommentEndpoint({ id: 1 })}`,
        async () => {
          await firstAnswered;

          return new HttpResponse(null, { status: 202 });
        },
        'slowDeleteComment1'
      );

      await userEvent.click(screen.getByLabelText('Select row 1'));
      await userEvent.click(screen.getByLabelText('Select row 2'));
      await userEvent.click(
        screen.getByRole('button', { name: selectionButtonName(2) })
      );
      const confirm = await screen.findByRole('button', { name: labelDelete });
      await userEvent.click(confirm);

      await waitForRequest('@deleteComment2');
      await userEvent.click(screen.getByLabelText('Select row 3'));
      expect(confirm).toBeDisabled();

      answerFirst();

      await waitForRequest('@slowDeleteComment1');
      expect(
        await screen.findByText(labelDeletionRequested)
      ).toBeInTheDocument();
      expect(
        await screen.findByRole('button', { name: selectionButtonName(1) })
      ).toBeInTheDocument();
    });

    it('lets a forbidden deletion leave the selection, as it would be refused again', async () => {
      await initializeListing({ deleteForbidden: [2] });

      await userEvent.click(screen.getByLabelText('Select row 1'));
      await userEvent.click(screen.getByLabelText('Select row 2'));
      await userEvent.click(screen.getByTestId('delete-comments'));
      await userEvent.click(
        await screen.findByRole('button', { name: labelDelete })
      );

      expect(
        await screen.findByText(
          `1 of the 2 comments could not be deleted: ${deleteForbiddenMessage}`
        )
      ).toBeInTheDocument();
      await waitFor(() => {
        expect(screen.queryByTestId('delete-comments')).not.toBeInTheDocument();
      });
    });
  });
};
