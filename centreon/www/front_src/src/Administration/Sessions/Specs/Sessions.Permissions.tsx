import { waitForRequest } from '@test-setup/api';
import { screen } from '@testing-library/react';

import {
  labelDisconnectUser,
  labelLastLdapSync,
  labelLogoutUser,
  labelRefreshLdap,
  labelSynchronizeLdap
} from '../translatedLabels';
import initialize from './initialize';

export default () => {
  describe('Permissions: ', () => {
    it('lists every session to a user who is not an administrator, without the LDAP and logout columns', async () => {
      initialize({ isAdmin: false });

      await waitForRequest('@getSessions');
      // every user's address, as the legacy page showed them
      expect(await screen.findByText('2001:db8::13')).toBeVisible();
      expect(screen.getByText('192.0.2.11')).toBeVisible();

      [labelLastLdapSync, labelRefreshLdap, labelLogoutUser].forEach((name) => {
        expect(screen.queryByText(name)).toBeNull();
      });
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
