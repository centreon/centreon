import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { labelSearch } from '../../ConfigurationBase/translatedLabels';
import {
  labelAlias,
  labelCreateServiceTemplate,
  labelName,
  labelScheduling,
  labelServiceTemplates,
  labelTemplate,
  labelWelcomeToServiceTemplates
} from '../translatedLabels';
import initialize from './initialize';
import { serviceTemplateIcon } from './utils';

// The listing's own empty row, from `@centreon/ui` (not exported from it).
const labelNoResultFound = 'No result found';

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<ReturnType<typeof initialize>> => {
  const result = initialize(props);

  await waitForRequest('@getAllServiceTemplates');
  await screen.findByText('generic-service-custom');

  return result;
};

export default () => {
  describe('Listing: ', () => {
    it('reads the listing from API Platform, sorted by name, unlocked only', async () => {
      initialize();

      // The intercept glob matches the legacy base too, so assert the URL.
      const { request } = await waitForRequest('@getAllServiceTemplates');

      expect(request.url.pathname).toContain(
        '/api/configuration/service_templates'
      );
      expect(request.url.pathname).not.toContain('/api/latest');
      expect(request.url.searchParams.get('page')).toBe('1');
      expect(request.url.searchParams.get('itemsPerPage')).toBe('10');
      expect(request.url.searchParams.get('sort[name]')).toBe('asc');
      // Absent, not `false`: the endpoint then lists unlocked templates only.
      expect(request.url.searchParams.has('include_locked')).toBe(false);

      expect(screen.getByLabelText('page header title')).toHaveTextContent(
        labelServiceTemplates
      );
    });

    it('decodes the rows, icons and parents despite their JSON-LD keys', async () => {
      const { queryErrors } = await initializeListing();

      expect(screen.getByText('generic-service-custom')).toBeVisible();
      expect(screen.getByText('Generic service')).toBeVisible();
      expect(screen.getByText('OS-Linux-SNMP-cpu-custom')).toBeVisible();
      expect(
        screen.getByRole('link', { name: 'OS-Linux-SNMP-cpu' })
      ).toBeVisible();
      // The image replaces its placeholder once loaded.
      await waitFor(() => {
        expect(screen.getByAltText('centreon.png')).toHaveAttribute(
          'src',
          serviceTemplateIcon
        );
      });
      expect(queryErrors).toEqual([]);
    });

    it('sorts by name descending when the name column is clicked', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText(`Column ${labelName}`));

      const { request } = await waitForRequest('@getAllServiceTemplates');

      expect(request.url.searchParams.get('sort[name]')).toBe('desc');
    });

    it('sorts by alias when the alias column is clicked', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText(`Column ${labelAlias}`));

      const { request } = await waitForRequest('@getAllServiceTemplates');

      // A newly picked column sorts descending first, as on every listing.
      expect(request.url.searchParams.get('sort[alias]')).toBe('desc');
      expect(request.url.searchParams.get('sort[name]')).toBeNull();
    });

    it('offers no sort on the scheduling and template columns', async () => {
      await initializeListing();

      // Labels render, so the missing sort buttons are not a render gap.
      expect(screen.getAllByText(labelScheduling)[0]).toBeVisible();
      expect(screen.getAllByText(labelTemplate)[0]).toBeVisible();

      expect(
        screen.queryByLabelText(`Column ${labelScheduling}`)
      ).not.toBeInTheDocument();
      expect(
        screen.queryByLabelText(`Column ${labelTemplate}`)
      ).not.toBeInTheDocument();
    });

    it('requests the next page', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText('Next page'));

      const { request } = await waitForRequest('@getAllServiceTemplates');

      expect(request.url.searchParams.get('page')).toBe('2');
    });

    it('sends the page size the user picks', async () => {
      await initializeListing();

      await userEvent.click(
        within(await screen.findByTestId('Listing Pagination')).getByRole(
          'combobox'
        )
      );
      await userEvent.click(await screen.findByRole('option', { name: '20' }));

      const { request } = await waitForRequest('@getAllServiceTemplates');

      expect(request.url.searchParams.get('itemsPerPage')).toBe('20');
    });

    it('displays the welcome page when no service template exists', async () => {
      initialize({ isEmpty: true });

      await waitForRequest('@getAllServiceTemplates');

      expect(
        await screen.findByText(labelWelcomeToServiceTemplates)
      ).toBeVisible();

      const emptyState = screen.getByTestId('data-table-empty-state');
      const create = within(emptyState).getByRole('button', { name: 'create' });

      expect(create).toHaveTextContent(
        new RegExp(`^${labelCreateServiceTemplate}$`)
      );
      expect(create).toBeEnabled();
    });

    it('keeps the listing, empty, when the filters match no service template', async () => {
      window.localStorage.setItem(
        'filters_service_templates',
        JSON.stringify({ include_locked: false, name: 'nothing matches' })
      );

      initialize({ isEmpty: true });

      await waitForRequest('@getAllServiceTemplates');

      expect(await screen.findByText(labelNoResultFound)).toBeVisible();
      expect(
        screen.queryByText(labelWelcomeToServiceTemplates)
      ).not.toBeInTheDocument();
      expect(screen.getByPlaceholderText(labelSearch)).toHaveValue(
        'nothing matches'
      );
    });

    it('offers no way to create from the welcome page without write access', async () => {
      initialize({ hasWriteAccess: false, isEmpty: true });

      await waitForRequest('@getAllServiceTemplates');

      expect(
        await screen.findByText(labelWelcomeToServiceTemplates)
      ).toBeVisible();
      expect(
        screen.queryByText(labelCreateServiceTemplate)
      ).not.toBeInTheDocument();
    });
  });
};
