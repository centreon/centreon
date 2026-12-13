import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelDelete,
  labelDeleteCommentTitle,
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

export default () => {
  describe('Delete: ', () => {
    it('deletes a comment once confirmed, naming its resource', async () => {
      await initializeListing();

      await userEvent.click(screen.getByTestId('delete-comment-1'));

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
      await userEvent.click(screen.getByTestId('delete-comments'));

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

      await userEvent.click(screen.getByTestId('delete-comment-1'));
      await userEvent.click(
        await screen.findByRole('button', { name: 'Cancel' })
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
      await userEvent.click(screen.getByTestId('delete-comments'));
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
      expect(await screen.findByTestId('delete-comments')).toHaveTextContent(
        'Delete (1)'
      );
      await waitForRequest('@getComments');
    });

    it('reports the reason of a refused deletion', async () => {
      await initializeListing({ deleteFails: [1] });

      await userEvent.click(screen.getByTestId('delete-comment-1'));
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
      await userEvent.click(screen.getByTestId('delete-comments'));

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
      await userEvent.click(screen.getByTestId('delete-comments'));
      await userEvent.click(
        await screen.findByRole('button', { name: labelDelete })
      );

      expect(
        await screen.findByText(
          `None of the 2 comments could be deleted: ${deleteRefusedMessage}`
        )
      ).toBeInTheDocument();
      expect(await screen.findByTestId('delete-comments')).toHaveTextContent(
        'Delete (2)'
      );
    });

    it('takes a comment already gone as deleted', async () => {
      await initializeListing({ deleteGone: [1] });

      await userEvent.click(screen.getByTestId('delete-comment-1'));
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
      await userEvent.click(screen.getByTestId('delete-comment-1'));
      await userEvent.click(
        await screen.findByRole('button', { name: labelDelete })
      );

      await waitForRequest('@deleteComment1');
      expect(
        await screen.findByText(labelDeletionRequested)
      ).toBeInTheDocument();
      expect(screen.getByTestId('delete-comments')).toHaveTextContent(
        'Delete (1)'
      );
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
