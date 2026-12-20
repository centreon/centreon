import { rs } from '@rstest/core';
import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelAdministrator,
  labelConfirm,
  labelDisabled,
  labelDisconnectUser,
  labelIpAddress,
  labelLastRequest,
  labelPosition,
  labelRetry,
  labelSessions,
  labelSessionsLoadFailed,
  labelUser,
  labelUsers
} from '../translatedLabels';
import initialize, { answerListing } from './initialize';
import { markupName, rowOf } from './utils';

const initializeListing = async (): Promise<void> => {
  initialize();

  const { request } = await waitForRequest('@getSessions');
  expect(request.url.pathname).toMatch(/\/api\/administration\/sessions$/);
  expect(request.url.search).toBe('');
  await screen.findByText('192.0.2.10');
};

export default () => {
  describe('Listing: ', () => {
    it('lists every session, a user once per session', async () => {
      await initializeListing();

      expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent(
        labelSessions
      );
      [labelUsers, labelIpAddress, labelPosition, labelLastRequest].forEach(
        (name) => {
          expect(screen.getByText(name)).toBeVisible();
        }
      );
      expect(
        screen.getAllByRole('link', { name: 'directory-user' })
      ).toHaveLength(2);
      [
        '192.0.2.10',
        '192.0.2.11',
        '192.0.2.12',
        '2001:db8::13',
        '192.0.2.14'
      ].forEach((ipAddress) => {
        expect(screen.getByText(ipAddress)).toBeVisible();
      });
    });

    it('keeps the order the API sends', async () => {
      await initializeListing();

      const ipAddresses = screen
        .getAllByText(/^(192\.0\.2\.\d+|2001:db8::13)$/)
        .map((element) => element.textContent);
      expect(ipAddresses).toEqual([
        '192.0.2.10',
        '192.0.2.11',
        '192.0.2.12',
        '2001:db8::13',
        '192.0.2.14'
      ]);
    });

    it('tells an administrator from another user', async () => {
      await initializeListing();

      expect(
        within(rowOf('192.0.2.10')).getByRole('img', {
          name: labelAdministrator
        })
      ).toBeVisible();
      expect(
        within(rowOf('192.0.2.11')).getByRole('img', { name: labelUser })
      ).toBeVisible();
    });

    it('tells a Cloud administrator as an administrator', async () => {
      initialize({ withCloudAdministrator: true });

      await waitForRequest('@getSessions');
      await screen.findByText('192.0.2.16');
      expect(
        within(rowOf('192.0.2.16')).getByRole('img', {
          name: labelAdministrator
        })
      ).toBeVisible();
    });

    it('keeps listing a disabled user, with a badge', async () => {
      await initializeListing();

      expect(
        within(rowOf('192.0.2.14')).getByText(labelDisabled)
      ).toBeVisible();
      expect(screen.getAllByText(labelDisabled)).toHaveLength(1);
    });

    it('links the user to their contact form', async () => {
      await initializeListing();

      expect(
        within(rowOf('192.0.2.11')).getByRole('link', {
          name: 'directory-user'
        })
      ).toHaveAttribute('href', '/main.php?p=60301&o=w&contact_id=2');
    });

    it('shows the user as plain text to a viewer who may not open the contact forms', async () => {
      initialize({ allowedPages: [] });
      await waitForRequest('@getSessions');

      await screen.findByText('192.0.2.11');
      expect(
        within(rowOf('192.0.2.11')).getByText('directory-user')
      ).toBeVisible();
      expect(screen.queryByRole('link', { name: 'directory-user' })).toBeNull();
    });

    it('shows a user name as text, never as markup', async () => {
      await initializeListing();

      expect(
        within(rowOf('2001:db8::13')).getByRole('link', { name: markupName })
      ).toBeVisible();
      expect(document.querySelector('img[src="x"]')).toBeNull();
    });

    it('links the position to its page, React or legacy', async () => {
      await initializeListing();

      expect(
        within(rowOf('192.0.2.10')).getByRole('link', { name: 'Sessions' })
      ).toHaveAttribute('href', '/administration/sessions');
      expect(
        within(rowOf('2001:db8::13')).getByRole('link', {
          name: 'Centreon UI'
        })
      ).toHaveAttribute('href', '/main.php?p=50110&o=general');
      expect(within(rowOf('192.0.2.12')).queryAllByRole('link')).toHaveLength(
        1
      );
    });

    it('shows the date and time of the last request in the user time zone', async () => {
      await initializeListing();

      expect(
        within(rowOf('192.0.2.10')).getByText('December 19, 2026 10:30 AM')
      ).toBeVisible();
      // the next day in Paris
      expect(
        within(rowOf('2001:db8::13')).getByText('December 19, 2026 12:59 AM')
      ).toBeVisible();
      // never recorded: the only date of the row is the LDAP synchronization
      expect(
        within(rowOf('192.0.2.12'))
          .getAllByText(/\d{1,2}:\d{2} [AP]M$/)
          .map(({ textContent }) => textContent)
      ).toEqual(['July 22, 2023 6:26 AM']);
    });

    it('offers to load the sessions again when they could not be', async () => {
      // the API client logs every failed request
      const consoleError = rs
        .spyOn(console, 'error')
        .mockImplementation(() => undefined);
      initialize({ listFails: true });

      await waitForRequest('@getSessions');

      const alert = await screen.findByRole('alert');
      expect(within(alert).getByText(labelSessionsLoadFailed)).toBeVisible();

      await userEvent.click(
        within(alert).getByRole('button', { name: labelRetry })
      );

      await waitForRequest('@getSessions');
      expect(consoleError).toHaveBeenCalled();
    });

    it('lists the sessions once a retry succeeds', async () => {
      rs.spyOn(console, 'error').mockImplementation(() => undefined);
      initialize({ listFails: true });
      await waitForRequest('@getSessions');
      const alert = await screen.findByRole('alert');

      answerListing();
      await userEvent.click(
        within(alert).getByRole('button', { name: labelRetry })
      );

      await waitForRequest('@getSessions');
      expect(await screen.findByText('192.0.2.11')).toBeVisible();
      expect(screen.queryByText(labelSessionsLoadFailed)).toBeNull();
    });

    it('keeps the sessions of the last load, with a warning, when a reload fails', async () => {
      rs.spyOn(console, 'error').mockImplementation(() => undefined);
      await initializeListing();

      await userEvent.click(
        within(rowOf('192.0.2.12')).getByRole('button', {
          name: labelDisconnectUser
        })
      );
      answerListing({ fails: true });
      await userEvent.click(
        within(await screen.findByRole('dialog')).getByRole('button', {
          name: labelConfirm
        })
      );

      await waitForRequest('@logoutUser');
      await waitForRequest('@getSessions');
      expect(await screen.findByText(labelSessionsLoadFailed)).toBeVisible();
      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });
      expect(screen.getByText('192.0.2.12')).toBeVisible();
      expect(screen.getByText('192.0.2.10')).toBeVisible();
    });
  });
};
