import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelClear,
  labelFilters,
  labelSearch
} from '../../ConfigurationBase/translatedLabels';
import { labelLockedElements, labelName } from '../translatedLabels';
import initialize from './initialize';

const openAdvancedFilters = async (): Promise<HTMLElement> => {
  await userEvent.click(await screen.findByTestId(labelFilters));

  const panel = await screen.findByTestId('advanced-filters');

  await waitFor(() => expect(panel).toBeVisible());

  return panel;
};

const initializeWithAdvancedFilters = async (): Promise<HTMLElement> => {
  initialize();

  await waitForRequest('@getAllServiceTemplates');
  await screen.findByText('generic-service-custom');

  return openAdvancedFilters();
};

// The checkbox carries the label as its test id.
const getLockedElements = (panel: HTMLElement): HTMLInputElement =>
  within(within(panel).getByTestId(labelLockedElements)).getByRole(
    'checkbox'
  ) as HTMLInputElement;

const search = async (): Promise<void> => {
  await userEvent.click(screen.getByTestId(labelSearch));
};

export default () => {
  describe('Filters: ', () => {
    it('offers the name and locked elements filters, the latter unchecked', async () => {
      const panel = await initializeWithAdvancedFilters();

      expect(within(panel).getAllByText(labelName)[0]).toBeVisible();
      expect(within(panel).getByText(labelLockedElements)).toBeVisible();
      expect(getLockedElements(panel)).not.toBeChecked();
    });

    it('sends the searched name as `name[lk]`', async () => {
      initialize();

      await waitForRequest('@getAllServiceTemplates');
      await screen.findByText('generic-service-custom');

      await userEvent.type(screen.getByPlaceholderText(labelSearch), 'cpu');

      // Sent once the typing settles.
      const { request } = await waitForRequest('@getAllServiceTemplates');

      expect(request.url.searchParams.get('name[lk]')).toBe('cpu');
    });

    it('sends `include_locked=true` only while locked elements is checked', async () => {
      const panel = await initializeWithAdvancedFilters();

      await userEvent.click(getLockedElements(panel));
      await search();

      const { request: checked } = await waitForRequest(
        '@getAllServiceTemplates'
      );

      expect(checked.url.searchParams.get('include_locked')).toBe('true');

      await userEvent.click(getLockedElements(panel));
      await search();

      const { request: unchecked } = await waitForRequest(
        '@getAllServiceTemplates'
      );

      expect(unchecked.url.searchParams.has('include_locked')).toBe(false);
    });

    it('drops the locked elements filter with the clear action', async () => {
      const panel = await initializeWithAdvancedFilters();

      await userEvent.click(getLockedElements(panel));
      await search();

      await waitForRequest('@getAllServiceTemplates');

      await userEvent.click(screen.getByTestId(labelClear));

      const { request } = await waitForRequest('@getAllServiceTemplates');

      expect(request.url.searchParams.has('include_locked')).toBe(false);
      expect(getLockedElements(panel)).not.toBeChecked();
    });

    it('opens with the filters kept in local storage, and requests with them', async () => {
      window.localStorage.setItem(
        'filters_service_templates',
        JSON.stringify({ include_locked: true, name: 'cpu' })
      );

      initialize();

      await waitForRequest('@getAllServiceTemplates');

      const [{ request: first }] = getRequestCalls('@getAllServiceTemplates');

      expect(first.url.searchParams.get('name[lk]')).toBe('cpu');
      expect(first.url.searchParams.get('include_locked')).toBe('true');

      expect(await screen.findByPlaceholderText(labelSearch)).toHaveValue(
        'cpu'
      );
      expect(getLockedElements(await openAdvancedFilters())).toBeChecked();
    });

    it('keeps the filters in local storage so they survive navigation', async () => {
      const panel = await initializeWithAdvancedFilters();

      await userEvent.click(getLockedElements(panel));
      await search();

      await waitForRequest('@getAllServiceTemplates');

      await waitFor(() => {
        const stored = JSON.parse(
          window.localStorage.getItem('filters_service_templates') as string
        );

        expect(stored.include_locked).toBe(true);
      });
    });
  });
};
