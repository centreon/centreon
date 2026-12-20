import { rs } from '@rstest/core';
import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelActionUnconfirmed,
  labelCancel,
  labelCannotLogOutYourself,
  labelCannotSynchronizeYourself,
  labelConfirm,
  labelDisconnectUser,
  labelLastLdapSync,
  labelLdapAuthenticationDisabled,
  labelLdapSynchronizationRequested,
  labelLogoutUser,
  labelRefreshLdap,
  labelSynchronizeLdap,
  labelUserDisconnected
} from '../translatedLabels';
import initialize, {
  answerLdapSynchronizationWith,
  answerLogoutWith,
  type InitializeProps,
  ldapSynchronizationRefusedMessage,
  listWithoutLdapUser,
  logoutRefusedMessage,
  unconfirmedAnswerMessages,
  unconfirmedAnswers
} from './initialize';
import { ldapUserId, markupName, rowOf } from './utils';

const initializeListing = async (
  props: InitializeProps = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getSessions');
  await screen.findByText('192.0.2.10');
};

// The API client and the action hooks log failed requests to the console.
const silenceRefusals = () =>
  rs.spyOn(console, 'error').mockImplementation(() => undefined);

// A disabled button takes no pointer event: its tooltip opens over its wrapper.
const expectRefusal = async (
  button: HTMLElement,
  reason: string
): Promise<void> => {
  expect(button).toBeDisabled();
  await userEvent.hover(button.parentElement as HTMLElement);
  expect(await screen.findByRole('tooltip')).toHaveTextContent(reason);
};

// An unconfirmed action is told once, by the page.
const expectNoMessageOfTheApiClient = (): void => {
  unconfirmedAnswerMessages.forEach((message) => {
    expect(screen.queryByText(message)).toBeNull();
  });
};

const openLogoutDialog = async (ipAddress: string): Promise<HTMLElement> => {
  await userEvent.click(
    within(rowOf(ipAddress)).getByRole('button', { name: labelDisconnectUser })
  );

  return screen.findByRole('dialog');
};

const openLdapDialog = async (): Promise<HTMLElement> => {
  await userEvent.click(
    within(rowOf('192.0.2.11')).getByRole('button', {
      name: labelSynchronizeLdap
    })
  );

  return screen.findByRole('dialog');
};

export default () => {
  describe('Actions: ', () => {
    it('shows an administrator the LDAP and logout columns', async () => {
      await initializeListing();

      [labelLastLdapSync, labelRefreshLdap, labelLogoutUser].forEach((name) => {
        expect(screen.getByText(name)).toBeVisible();
      });
    });

    it('shows when an LDAP user was last synchronized, a dash when never, nothing for another user', async () => {
      await initializeListing();

      expect(
        within(rowOf('192.0.2.11')).getByText('July 22, 2023 6:26 AM')
      ).toBeVisible();
      expect(within(rowOf('192.0.2.14')).getByText('-')).toBeVisible();
      expect(within(rowOf('2001:db8::13')).queryByText('-')).toBeNull();
    });

    it('offers the LDAP synchronization of the LDAP users only, the logout of every user', async () => {
      await initializeListing();

      ['192.0.2.11', '192.0.2.12', '192.0.2.14'].forEach((ipAddress) => {
        expect(
          within(rowOf(ipAddress)).getByRole('button', {
            name: labelSynchronizeLdap
          })
        ).toBeVisible();
      });
      ['192.0.2.10', '2001:db8::13'].forEach((ipAddress) => {
        expect(
          within(rowOf(ipAddress)).queryByRole('button', {
            name: labelSynchronizeLdap
          })
        ).toBeNull();
      });
      expect(
        screen.getAllByRole('button', { name: labelDisconnectUser })
      ).toHaveLength(5);
    });

    it('does not let an administrator log themselves out, and tells why', async () => {
      await initializeListing();

      await expectRefusal(
        within(rowOf('192.0.2.10')).getByRole('button', {
          name: labelDisconnectUser
        }),
        labelCannotLogOutYourself
      );
      expect(
        within(rowOf('192.0.2.11')).getByRole('button', {
          name: labelDisconnectUser
        })
      ).toBeEnabled();
    });

    it('does not let an LDAP user request their own synchronization, and tells why', async () => {
      await initializeListing({ viewerId: ldapUserId });

      await expectRefusal(
        within(rowOf('192.0.2.11')).getByRole('button', {
          name: labelSynchronizeLdap
        }),
        labelCannotSynchronizeYourself
      );
      expect(
        within(rowOf('192.0.2.14')).getByRole('button', {
          name: labelSynchronizeLdap
        })
      ).toBeEnabled();
    });

    it('does not offer an LDAP synchronization while LDAP authentication is disabled, and tells why', async () => {
      await initializeListing({ isLdapAuthenticationDisabled: true });

      await expectRefusal(
        within(rowOf('192.0.2.11')).getByRole('button', {
          name: labelSynchronizeLdap
        }),
        labelLdapAuthenticationDisabled
      );
      expect(
        within(rowOf('192.0.2.11')).getByRole('button', {
          name: labelDisconnectUser
        })
      ).toBeEnabled();
    });

    it('asks for confirmation, naming the user, before logging them out', async () => {
      await initializeListing();

      const dialog = await openLogoutDialog('192.0.2.12');

      expect(
        within(dialog).getByText(
          'directory-user will be logged out of every browser, and will have to log in again.'
        )
      ).toBeVisible();
      expect(getRequestCalls('@logoutUser')).toHaveLength(0);
    });

    it('names a user as text in the confirmation, never as markup', async () => {
      await initializeListing();

      const dialog = await openLogoutDialog('2001:db8::13');

      expect(
        within(dialog).getByText(
          `${markupName} will be logged out of every browser, and will have to log in again.`
        )
      ).toBeVisible();
      expect(document.querySelector('img[src="x"]')).toBeNull();
    });

    it('logs nobody out when the confirmation is cancelled', async () => {
      await initializeListing();

      const dialog = await openLogoutDialog('192.0.2.12');
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelCancel })
      );

      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });
      expect(getRequestCalls('@logoutUser')).toHaveLength(0);
    });

    it('keeps naming the user while the logout confirmation closes', async () => {
      await initializeListing();

      const dialog = await openLogoutDialog('192.0.2.12');
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelCancel })
      );

      // the dialog fades out before it is removed
      expect(dialog).toHaveTextContent(
        'directory-user will be logged out of every browser'
      );
      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });
    });

    it('logs the user out of every browser once confirmed, then lists the sessions again', async () => {
      await initializeListing();

      const dialog = await openLogoutDialog('192.0.2.12');
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelConfirm })
      );

      const { request } = await waitForRequest('@logoutUser');
      expect(request.method).toBe('DELETE');
      expect(request.url.pathname).toMatch(
        /\/api\/administration\/sessions\/users\/2$/
      );
      expect(await screen.findByText(labelUserDisconnected)).toBeVisible();
      await waitForRequest('@getSessions');
      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });
    });

    it('keeps the confirmation open and tells why a logout is refused', async () => {
      const consoleError = silenceRefusals();
      await initializeListing({ logoutRefused: true });

      const dialog = await openLogoutDialog('2001:db8::13');
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelConfirm })
      );

      await waitForRequest('@logoutUser');
      expect(await screen.findByText(logoutRefusedMessage)).toBeVisible();
      expect(screen.queryByText(labelUserDisconnected)).toBeNull();
      expect(screen.getByRole('dialog')).toBeVisible();
      expect(consoleError).toHaveBeenCalled();
    });

    it('asks for confirmation, warning that the user will be logged out, before requesting an LDAP synchronization', async () => {
      await initializeListing();

      const dialog = await openLdapDialog();

      expect(
        within(dialog).getByText(
          'directory-user will be logged out of every browser: their data is read again from the LDAP directory when they log in again.'
        )
      ).toBeVisible();
      expect(getRequestCalls('@requestLdapSynchronization')).toHaveLength(0);
    });

    it('requests nothing when the confirmation is cancelled', async () => {
      await initializeListing();

      const dialog = await openLdapDialog();
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelCancel })
      );

      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });
      expect(getRequestCalls('@requestLdapSynchronization')).toHaveLength(0);
    });

    it('keeps naming the user while the LDAP synchronization confirmation closes', async () => {
      await initializeListing();

      const dialog = await openLdapDialog();
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelCancel })
      );

      expect(dialog).toHaveTextContent(
        'directory-user will be logged out of every browser'
      );
      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });
    });

    it('requests the LDAP synchronization once confirmed, then lists the sessions again', async () => {
      await initializeListing();

      const dialog = await openLdapDialog();
      listWithoutLdapUser();
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelConfirm })
      );

      const { request } = await waitForRequest('@requestLdapSynchronization');
      expect(request.method).toBe('POST');
      expect(request.url.pathname).toMatch(
        /\/api\/administration\/sessions\/users\/2\/ldap_synchronization$/
      );
      expect(request.body).toBeUndefined();
      expect(
        await screen.findByText(labelLdapSynchronizationRequested)
      ).toBeVisible();
      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });
      await waitForRequest('@getSessions');
      await waitFor(() => {
        expect(screen.queryByText('192.0.2.11')).toBeNull();
      });
    });

    it('keeps the confirmation open and tells why a synchronization is refused', async () => {
      const consoleError = silenceRefusals();
      await initializeListing({ ldapSynchronizationRefused: true });

      const dialog = await openLdapDialog();
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelConfirm })
      );

      await waitForRequest('@requestLdapSynchronization');
      expect(
        await screen.findByText(ldapSynchronizationRefusedMessage)
      ).toBeVisible();
      expect(screen.getByRole('dialog')).toBeVisible();
      expect(consoleError).toHaveBeenCalled();
    });

    Object.entries(unconfirmedAnswers).forEach(([answerName, answer]) => {
      it(`does not take ${answerName} for a logout`, async () => {
        silenceRefusals();
        await initializeListing();
        answerLogoutWith(answer);

        const dialog = await openLogoutDialog('192.0.2.12');
        await userEvent.click(
          within(dialog).getByRole('button', { name: labelConfirm })
        );

        await waitForRequest('@logoutUser');
        expect(await screen.findByText(labelActionUnconfirmed)).toBeVisible();
        expect(screen.queryByText(labelUserDisconnected)).toBeNull();
        expectNoMessageOfTheApiClient();
        expect(screen.getByRole('dialog')).toBeVisible();
        // the listing is loaded again all the same
        await waitForRequest('@getSessions');
      });

      it(`does not take ${answerName} for an LDAP synchronization`, async () => {
        silenceRefusals();
        await initializeListing();
        answerLdapSynchronizationWith(answer);

        const dialog = await openLdapDialog();
        await userEvent.click(
          within(dialog).getByRole('button', { name: labelConfirm })
        );

        await waitForRequest('@requestLdapSynchronization');
        expect(await screen.findByText(labelActionUnconfirmed)).toBeVisible();
        expect(
          screen.queryByText(labelLdapSynchronizationRequested)
        ).toBeNull();
        expectNoMessageOfTheApiClient();
        expect(screen.getByRole('dialog')).toBeVisible();
        await waitForRequest('@getSessions');
      });
    });

    it('disables the actions while the sessions load again, so an action is not sent twice', async () => {
      await initializeListing();

      const dialog = await openLogoutDialog('192.0.2.12');
      listWithoutLdapUser(1000);
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelConfirm })
      );

      await waitForRequest('@logoutUser');
      await waitFor(() => {
        expect(
          within(rowOf('192.0.2.12')).getByRole('button', {
            name: labelDisconnectUser
          })
        ).toBeDisabled();
      });
      expect(
        within(rowOf('192.0.2.14')).getByRole('button', {
          name: labelSynchronizeLdap
        })
      ).toBeDisabled();
      expect(screen.getByRole('progressbar')).toBeVisible();

      await waitForRequest('@getSessions');
      await waitFor(() => {
        expect(screen.queryByText('192.0.2.12')).toBeNull();
      });
      expect(
        within(rowOf('192.0.2.14')).getByRole('button', {
          name: labelSynchronizeLdap
        })
      ).toBeEnabled();
    });

    it('does not open a dialog left open again on the next visit', async () => {
      const { renderPage, unmount } = initialize();
      await waitForRequest('@getSessions');
      await screen.findByText('192.0.2.11');
      await openLdapDialog();

      unmount();
      renderPage();

      await waitForRequest('@getSessions');
      await screen.findByText('192.0.2.11');
      expect(screen.queryByRole('dialog')).toBeNull();
    });
  });
};
