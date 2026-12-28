import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelClear,
  labelFilters,
  labelSearch
} from '../../ConfigurationBase/translatedLabels';
import {
  labelHostName,
  labelIncludeDisabledHosts,
  labelName,
  labelServiceTemplate,
  labelStatus
} from '../translatedLabels';
import { filtersInitialValues } from '../utils';
import initialize from './initialize';

const openAdvancedFilters = async (): Promise<HTMLElement> => {
  await userEvent.click(await screen.findByTestId(labelFilters));

  const panel = await screen.findByTestId('advanced-filters');

  await waitFor(() => expect(panel).toBeVisible());

  return panel;
};

const getPopper = (): HTMLElement =>
  document.querySelector('.MuiAutocomplete-popper') as HTMLElement;

const search = async (): Promise<void> => {
  await userEvent.click(screen.getByTestId(labelSearch));
};

const initializeWithAdvancedFilters = async (): Promise<HTMLElement> => {
  initialize();

  await waitForRequest('@getAllServices');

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

      [
        labelName,
        labelHostName,
        labelServiceTemplate,
        labelStatus,
        labelIncludeDisabledHosts
      ].forEach((label) => {
        expect(within(panel).getAllByText(label)[0]).toBeVisible();
      });
    });

    it('searches the service name from the search bar', async () => {
      initialize();

      await waitForRequest('@getAllServices');

      await userEvent.type(
        await screen.findByPlaceholderText(labelSearch),
        'cpu'
      );

      const { request } = await waitForRequest('@getAllServices');

      expect(request.url.searchParams.get('name[lk]')).toBe('cpu');
      expect(request.url.searchParams.get('host_name[lk]')).toBeNull();
    });

    it('searches on the service name and the host name separately', async () => {
      const panel = await initializeWithAdvancedFilters();

      await typeIn(panel, labelName, 'cpu');
      await typeIn(panel, labelHostName, 'host A');

      await search();

      const { request } = await waitForRequest('@getAllServices');

      expect(request.url.searchParams.get('name[lk]')).toBe('cpu');
      expect(request.url.searchParams.get('host_name[lk]')).toBe('host A');
    });

    it('sends the service template id as a query parameter', async () => {
      await initializeWithAdvancedFilters();

      await userEvent.click(screen.getByTestId(labelServiceTemplate));
      await waitForRequest('@getServiceTemplates');
      await waitFor(() => expect(getPopper()).not.toBeNull());
      await userEvent.click(
        await within(getPopper()).findByText('generic-passive-service')
      );

      await search();

      const { request } = await waitForRequest('@getAllServices');

      expect(request.url.searchParams.get('template_id')).toBe('31');
    });

    it('searches the service templates on the text typed in the selector', async () => {
      await initializeWithAdvancedFilters();

      await userEvent.click(screen.getByTestId(labelServiceTemplate));
      await waitForRequest('@getServiceTemplates');
      await userEvent.type(screen.getByTestId(labelServiceTemplate), 'generic');

      await waitFor(async () => {
        const { request } = await waitForRequest('@getServiceTemplates');

        expect(request.url.searchParams.get('name[lk]')).toBe('generic');
      });
    });

    it('sends the status as `activated`', async () => {
      const panel = await initializeWithAdvancedFilters();

      const status = within(panel).getAllByText(labelStatus)[0];

      await userEvent.click(
        status.parentElement?.querySelector('input') as HTMLInputElement
      );

      await search();

      const { request } = await waitForRequest('@getAllServices');

      expect(request.url.searchParams.get('activated')).toBe('true');
    });

    it('leaves out the services of disabled hosts unless asked', async () => {
      initialize();

      const { request: initial } = await waitForRequest('@getAllServices');

      expect(initial.url.searchParams.get('host_activated')).toBe('true');

      await openAdvancedFilters();

      await userEvent.click(screen.getByTestId(labelIncludeDisabledHosts));

      await search();

      const { request } = await waitForRequest('@getAllServices');

      expect(request.url.searchParams.get('host_activated')).toBeNull();
    });

    it('drops every filter with the clear action', async () => {
      const panel = await initializeWithAdvancedFilters();

      await typeIn(panel, labelHostName, 'host A');

      await search();

      await waitForRequest('@getAllServices');

      await userEvent.click(screen.getByTestId(labelClear));

      const { request } = await waitForRequest('@getAllServices');

      // An empty text filter is left out of the query altogether.
      expect(request.url.searchParams.get('host_name[lk]')).toBeNull();
    });

    it('opens on the services of the host given in the URL, then leaves the URL', async () => {
      // Filters left from an earlier visit give way to the host.
      window.localStorage.setItem(
        'filters_services',
        JSON.stringify({ ...filtersInitialValues, name: 'cpu' })
      );

      initialize({ searchParams: '?host=host%20A' });

      const { request } = await waitForRequest('@getAllServices');

      expect(request.url.searchParams.get('host_name[lk]')).toBe('host A');
      expect(request.url.searchParams.get('name[lk]')).toBeNull();

      await waitFor(() => expect(window.location.search).toBe(''));

      const panel = await openAdvancedFilters();

      expect(within(panel).getByLabelText(labelHostName)).toHaveValue('host A');
    });

    it('opens on the services of the host given in the URL on a first visit', async () => {
      initialize({ searchParams: '?host=web%2001' });

      const { request } = await waitForRequest('@getAllServices');

      expect(request.url.searchParams.get('host_name[lk]')).toBe('web 01');

      await waitFor(() => expect(window.location.search).toBe(''));

      const stored = JSON.parse(
        window.localStorage.getItem('filters_services') as string
      );

      expect(stored.host_name).toBe('web 01');
    });

    it('opens the services of the host on the first page, whatever page another listing was on', async () => {
      initialize({ page: 3, searchParams: '?host=host%20A' });

      const { request } = await waitForRequest('@getAllServices');

      expect(request.url.searchParams.get('page')).toBe('1');
    });

    it('opens on the first page without a host in the URL, whatever page another listing was on', async () => {
      initialize({ page: 3 });

      const { request } = await waitForRequest('@getAllServices');

      expect(request.url.searchParams.get('page')).toBe('1');
    });

    it('keeps a form deep link next to the host in the URL', async () => {
      initialize({ searchParams: '?host=host%20A&mode=edit&id=0' });

      await waitForRequest('@getService0');

      await waitFor(() =>
        expect(window.location.search).toBe('?mode=edit&id=0')
      );
      expect(await screen.findByTestId('form-panel')).toBeVisible();
    });

    it('keeps the filters in local storage so they survive navigation', async () => {
      const panel = await initializeWithAdvancedFilters();

      await typeIn(panel, labelHostName, 'host A');

      await search();

      await waitForRequest('@getAllServices');

      await waitFor(() => {
        const stored = JSON.parse(
          window.localStorage.getItem('filters_services') as string
        );

        expect(stored.host_name).toBe('host A');
      });
    });
  });
};
