import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';

import { labelAdd } from '../../shared/translatedLabels';
import {
  labelAddComment,
  labelDeleteComment,
  labelNoComment
} from '../translatedLabels';
import initialize from './initialize';

const initializeListing = async (
  props: Parameters<typeof initialize>[0]
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getComments');
  await screen.findByText('Disk replaced');
};

export default () => {
  describe('Permissions: ', () => {
    it('offers no write to a user with the page in read-only mode', async () => {
      await initializeListing({ canWrite: false });

      expect(
        screen.queryByRole('button', { name: labelAdd })
      ).not.toBeInTheDocument();
      expect(screen.queryAllByLabelText(labelDeleteComment)).toHaveLength(0);
    });

    it('offers no write without any comment action right', async () => {
      await initializeListing({
        canCommentHosts: false,
        canCommentServices: false
      });

      expect(
        screen.queryByRole('button', { name: labelAdd })
      ).not.toBeInTheDocument();
      expect(screen.queryAllByLabelText(labelDeleteComment)).toHaveLength(0);
    });

    it('offers to delete only the comments of the kind of resource the user may comment', async () => {
      await initializeListing({ canCommentServices: false });

      // Only the host comment, out of one host and two service comments.
      expect(screen.getAllByLabelText(labelDeleteComment)).toHaveLength(1);
      expect(
        within(
          screen
            .getByText('Disk replaced')
            .closest('[role="row"]') as HTMLElement
        ).getByRole('button', { name: labelDeleteComment })
      ).toBeInTheDocument();
    });

    it('does not offer to add a first comment to a read-only user', async () => {
      initialize({ canWrite: false, isEmpty: true });
      await waitForRequest('@getComments');

      expect(await screen.findByText(labelNoComment)).toBeInTheDocument();
      expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
    });
  });
};
