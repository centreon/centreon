import { waitForRequest } from '@test-setup/api';
import { screen } from '@testing-library/react';

import {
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
  });
};
