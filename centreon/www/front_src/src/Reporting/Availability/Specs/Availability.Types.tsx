import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelHost,
  labelHostGroup,
  labelResourceType,
  labelSelectAHost,
  labelSelectAHostGroup,
  labelSelectAServiceGroup,
  labelService,
  labelServiceGroup
} from '../translatedLabels';
import initialize from './initialize';
import { hostId } from './utils';

const openTypes = async (): Promise<HTMLElement> => {
  await userEvent.click(
    await screen.findByRole('combobox', { name: labelResourceType })
  );

  return screen.findByRole('listbox');
};

export default (): void => {
  describe('Types: ', () => {
    it('opens on the first type the user may report on', async () => {
      initialize({ page: 'menu' });

      expect(await screen.findByText(labelSelectAHost)).toBeVisible();
      expect(window.location.pathname).toBe('/reporting/availability/hosts');
    });

    it('skips the types the user may not report on, and does not offer them', async () => {
      initialize({
        allowedPages: ['hostGroups', 'serviceGroups'],
        page: 'menu'
      });

      expect(await screen.findByText(labelSelectAHostGroup)).toBeVisible();
      const types = await openTypes();
      expect(
        within(types)
          .getAllByRole('option')
          .map(({ textContent }) => textContent)
      ).toEqual([labelHostGroup, labelServiceGroup]);
    });

    it('refuses a type the user may not report on', async () => {
      initialize({ allowedPages: ['hosts'], page: 'hostGroups' });

      expect(
        await screen.findByText('You are not allowed to see this page')
      ).toBeVisible();
      expect(screen.queryByText(labelSelectAHostGroup)).toBeNull();
    });

    it('refuses the page to a user without any type', async () => {
      initialize({ allowedPages: [], page: 'menu' });

      expect(
        await screen.findByText('You are not allowed to see this page')
      ).toBeVisible();
    });

    it('keeps the period from a type to another, and the host for its services', async () => {
      initialize({
        page: 'hosts',
        query: `?host=${hostId}&period=last_month`
      });

      const types = await openTypes();
      expect(
        within(types)
          .getAllByRole('option')
          .map(({ textContent }) => textContent)
      ).toEqual([labelHost, labelService, labelHostGroup, labelServiceGroup]);
      await userEvent.click(
        within(types).getByRole('option', { name: labelService })
      );
      await waitFor(() =>
        expect(window.location.pathname + window.location.search).toBe(
          `/reporting/availability/services?host=${hostId}&period=last_month`
        )
      );

      await userEvent.click(
        within(await openTypes()).getByRole('option', {
          name: labelServiceGroup
        })
      );
      expect(await screen.findByText(labelSelectAServiceGroup)).toBeVisible();
      expect(window.location.search).toBe('?period=last_month');
    });
  });
};
