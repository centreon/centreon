import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelAlias,
  labelClear,
  labelFilters,
  labelName,
  labelSearch
} from '../../ConfigurationBase/translatedLabels';
import { labelStatus } from '../translatedLabels';
import initialize from './initialize';

const openAdvancedFilters = async (): Promise<HTMLElement> => {
  await userEvent.click(await screen.findByTestId(labelFilters));

  const panel = await screen.findByTestId('advanced-filters');

  await waitFor(() => expect(panel).toBeVisible());

  return panel;
};

const search = async (): Promise<void> => {
  await userEvent.click(screen.getByTestId(labelSearch));
};

const initializeWithAdvancedFilters = async (): Promise<HTMLElement> => {
  initialize();

  await waitForRequest('@getAllServiceGroups');

  return openAdvancedFilters();
};

const typeIn = async (
  panel: HTMLElement,
  label: string,
  text: string
): Promise<void> => {
  await userEvent.type(within(panel).getByLabelText(label), text);
};

export default () => {
  describe('Filters: ', () => {
    it('offers the filters of the listing', async () => {
      const panel = await initializeWithAdvancedFilters();

      [labelName, labelAlias, labelStatus].forEach((label) => {
        expect(within(panel).getAllByText(label)[0]).toBeVisible();
      });
    });

    it('searches the name or the alias from the search bar', async () => {
      initialize();

      await waitForRequest('@getAllServiceGroups');

      await userEvent.type(
        await screen.findByPlaceholderText(labelSearch),
        'web'
      );

      const { request } = await waitForRequest('@getAllServiceGroups');

      // One `search` on both fields, as the legacy search box (MON-213279).
      expect(request.url.searchParams.get('search')).toBe('web');
      expect(request.url.searchParams.get('name[lk]')).toBeNull();
      expect(request.url.searchParams.get('alias[lk]')).toBeNull();
    });

    it('searches on the name and the alias separately', async () => {
      const panel = await initializeWithAdvancedFilters();

      await typeIn(panel, labelName, 'web');
      await typeIn(panel, labelAlias, 'Web services');

      await search();

      const { request } = await waitForRequest('@getAllServiceGroups');

      expect(request.url.searchParams.get('name[lk]')).toBe('web');
      expect(request.url.searchParams.get('alias[lk]')).toBe('Web services');
    });

    it('sends the status as `activated`', async () => {
      const panel = await initializeWithAdvancedFilters();

      const status = within(panel).getAllByText(labelStatus)[0];

      await userEvent.click(
        status.parentElement?.querySelector('input') as HTMLInputElement
      );

      await search();

      const { request } = await waitForRequest('@getAllServiceGroups');

      expect(request.url.searchParams.get('activated')).toBe('true');
      expect(request.url.searchParams.get('is_activated')).toBeNull();
    });

    it('drops every filter with the clear action', async () => {
      const panel = await initializeWithAdvancedFilters();

      await typeIn(panel, labelAlias, 'Web');

      await search();

      await waitForRequest('@getAllServiceGroups');

      await userEvent.click(screen.getByTestId(labelClear));

      const { request } = await waitForRequest('@getAllServiceGroups');

      // An empty text filter is left out of the query altogether.
      expect(request.url.searchParams.get('alias[lk]')).toBeNull();
    });

    it('keeps the filters in local storage so they survive navigation', async () => {
      const panel = await initializeWithAdvancedFilters();

      await typeIn(panel, labelAlias, 'Web');

      await search();

      await waitForRequest('@getAllServiceGroups');

      await waitFor(() => {
        const stored = JSON.parse(
          window.localStorage.getItem('filters_service_groups') as string
        );

        expect(stored.alias).toBe('Web');
      });
    });
  });
};
