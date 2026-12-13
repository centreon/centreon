import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelAdd,
  labelHosts,
  labelServices
} from '../../shared/translatedLabels';
import {
  labelCancelDowntime,
  labelHostGroups,
  labelNewDowntime,
  labelNoDowntime,
  labelPollers,
  labelScheduleDowntime,
  labelServiceGroups
} from '../translatedLabels';
import initialize from './initialize';

const initializeListing = async (
  props: Parameters<typeof initialize>[0]
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getDowntimes');
  await screen.findByText('Disk replacement');
};

const cancelButtonOf = (text: string): HTMLElement =>
  within(
    screen.getByText(text).closest('[role="row"]') as HTMLElement
  ).getByRole('button', { name: labelCancelDowntime });

const openForm = async (): Promise<void> => {
  await userEvent.click(screen.getByRole('button', { name: labelAdd }));
  await screen.findByText(labelNewDowntime);
};

export default () => {
  describe('Permissions: ', () => {
    it('offers no write to a user with the page in read-only mode', async () => {
      await initializeListing({ canWrite: false });

      expect(
        screen.queryByRole('button', { name: labelAdd })
      ).not.toBeInTheDocument();
      expect(
        screen.queryAllByRole('button', { name: labelCancelDowntime })
      ).toHaveLength(0);
    });

    it('offers no write without any downtime action right', async () => {
      await initializeListing({
        canScheduleHosts: false,
        canScheduleServices: false
      });

      expect(
        screen.queryByRole('button', { name: labelAdd })
      ).not.toBeInTheDocument();
      expect(
        screen.queryAllByRole('button', { name: labelCancelDowntime })
      ).toHaveLength(0);
    });

    it('offers to cancel the active downtimes only, of either kind with both rights', async () => {
      await initializeListing({});

      // Out of an active host downtime, an active service one, a finished
      // one and a cancelled one.
      expect(
        screen.getAllByRole('button', { name: labelCancelDowntime })
      ).toHaveLength(2);
      expect(cancelButtonOf('Disk replacement')).toBeInTheDocument();
      expect(cancelButtonOf('HTTP')).toBeInTheDocument();
    });

    it('offers to cancel and schedule on hosts only, with the host right only', async () => {
      await initializeListing({ canScheduleServices: false });

      expect(
        screen.getAllByRole('button', { name: labelCancelDowntime })
      ).toHaveLength(1);
      expect(cancelButtonOf('Disk replacement')).toBeInTheDocument();

      await openForm();
      expect(screen.getByLabelText(labelHosts)).toBeInTheDocument();
      expect(screen.getByLabelText(labelHostGroups)).toBeInTheDocument();
      expect(screen.getByLabelText(labelPollers)).toBeInTheDocument();
      expect(screen.queryByLabelText(labelServices)).not.toBeInTheDocument();
      expect(
        screen.queryByLabelText(labelServiceGroups)
      ).not.toBeInTheDocument();
    });

    it('offers to cancel and schedule on services only, with the service right only', async () => {
      await initializeListing({ canScheduleHosts: false });

      expect(
        screen.getAllByRole('button', { name: labelCancelDowntime })
      ).toHaveLength(1);
      expect(cancelButtonOf('HTTP')).toBeInTheDocument();

      await openForm();
      expect(screen.getByLabelText(labelServices)).toBeInTheDocument();
      expect(screen.getByLabelText(labelServiceGroups)).toBeInTheDocument();
      expect(screen.queryByLabelText(labelHosts)).not.toBeInTheDocument();
      expect(screen.queryByLabelText(labelHostGroups)).not.toBeInTheDocument();
      expect(screen.queryByLabelText(labelPollers)).not.toBeInTheDocument();
    });

    it('does not offer to schedule a first downtime to a read-only user', async () => {
      initialize({ canWrite: false, isEmpty: true });
      await waitForRequest('@getDowntimes');

      expect(await screen.findByText(labelNoDowntime)).toBeInTheDocument();
      expect(screen.queryByText(labelScheduleDowntime)).not.toBeInTheDocument();
    });
  });
};
