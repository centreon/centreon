import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelAdministrator,
  labelAdministratorSessionsProtected,
  labelCannotLogOutYourself,
  labelDisconnectUser,
  labelIpAddress,
  labelLastLdapSync,
  labelLastRequest,
  labelLogoutUser,
  labelPosition,
  labelRefreshLdap,
  labelSynchronizeLdap,
  labelUsers
} from '../translatedLabels';
import initialize from './initialize';
import { neverSyncedUserId, rowOfUser } from './utils';

export default () => {
  describe('Permissions: ', () => {
    it('lists every user and their last request to a user who is not an administrator, without where they are nor any action', async () => {
      initialize({ isAdmin: false });

      await waitForRequest('@getSessions');
      expect(
        await screen.findAllByRole('link', { name: 'directory-user' })
      ).toHaveLength(2);
      [labelUsers, labelLastRequest].forEach((name) => {
        expect(screen.getByText(name)).toBeVisible();
      });

      [
        labelIpAddress,
        labelPosition,
        labelLastLdapSync,
        labelRefreshLdap,
        labelLogoutUser
      ].forEach((name) => {
        expect(screen.queryByText(name)).toBeNull();
      });
      expect(screen.queryByText('192.0.2.11')).toBeNull();
      expect(screen.queryByRole('link', { name: 'Sessions' })).toBeNull();
      expect(
        screen.queryByRole('button', { name: labelSynchronizeLdap })
      ).toBeNull();
      expect(
        screen.queryByRole('button', { name: labelDisconnectUser })
      ).toBeNull();
      expect(screen.queryByText('-')).toBeNull();
    });

    it('lets a user with the read-write access act on every user but themselves and the administrators', async () => {
      initialize({
        canWrite: true,
        isAdmin: false,
        viewerId: neverSyncedUserId
      });

      await waitForRequest('@getSessions');
      await screen.findAllByText('directory-user');
      [labelLastLdapSync, labelRefreshLdap, labelLogoutUser].forEach((name) => {
        expect(screen.getByText(name)).toBeVisible();
      });
      expect(screen.queryByText(labelIpAddress)).toBeNull();

      const ldapUserRow = rowOfUser('directory-user');
      expect(
        within(ldapUserRow).getByText('July 22, 2023 6:26 AM')
      ).toBeVisible();
      expect(
        within(ldapUserRow).getByRole('button', { name: labelDisconnectUser })
      ).toBeEnabled();
      expect(
        within(ldapUserRow).getByRole('button', { name: labelSynchronizeLdap })
      ).toBeEnabled();

      const adminLogout = within(rowOfUser('admin')).getByRole('button', {
        name: labelDisconnectUser
      });
      expect(adminLogout).toBeDisabled();
      await userEvent.hover(adminLogout.parentElement as HTMLElement);
      expect(await screen.findByRole('tooltip')).toHaveTextContent(
        labelAdministratorSessionsProtected
      );

      expect(
        within(rowOfUser('new-directory-user')).getByRole('button', {
          name: labelDisconnectUser
        })
      ).toBeDisabled();
      await userEvent.unhover(adminLogout.parentElement as HTMLElement);
      await userEvent.hover(
        within(rowOfUser('new-directory-user')).getByRole('button', {
          name: labelDisconnectUser
        }).parentElement as HTMLElement
      );
      expect(
        await screen.findByRole('tooltip', {
          name: labelCannotLogOutYourself
        })
      ).toBeVisible();
    });

    it('does not let a user with the read-write access log a Cloud administrator out, and tells why', async () => {
      initialize({
        canWrite: true,
        isAdmin: false,
        viewerId: neverSyncedUserId,
        withCloudAdministrator: true
      });

      await waitForRequest('@getSessions');
      await screen.findByText('cloud-admin');

      const cloudAdminRow = rowOfUser('cloud-admin');
      expect(
        within(cloudAdminRow).getByRole('img', { name: labelAdministrator })
      ).toBeVisible();
      const cloudAdminLogout = within(cloudAdminRow).getByRole('button', {
        name: labelDisconnectUser
      });
      expect(cloudAdminLogout).toBeDisabled();
      await userEvent.hover(cloudAdminLogout.parentElement as HTMLElement);
      expect(await screen.findByRole('tooltip')).toHaveTextContent(
        labelAdministratorSessionsProtected
      );
    });

    it('does not let a user with the read-write access request the LDAP synchronization of an administrator, and tells why', async () => {
      initialize({
        canWrite: true,
        isAdmin: false,
        viewerId: neverSyncedUserId,
        withLdapAdministrator: true
      });

      await waitForRequest('@getSessions');
      await screen.findByText('directory-admin');

      const adminSynchronization = within(
        rowOfUser('directory-admin')
      ).getByRole('button', { name: labelSynchronizeLdap });
      expect(adminSynchronization).toBeDisabled();
      await userEvent.hover(adminSynchronization.parentElement as HTMLElement);
      expect(await screen.findByRole('tooltip')).toHaveTextContent(
        labelAdministratorSessionsProtected
      );
      expect(
        within(rowOfUser('directory-user')).getByRole('button', {
          name: labelSynchronizeLdap
        })
      ).toBeEnabled();
    });
  });
};
