import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';

import {
  labelActions,
  labelEnableDisable
} from '../../ConfigurationBase/translatedLabels';
import {
  labelAlias,
  labelName,
  labelScheduling,
  labelTemplate
} from '../translatedLabels';
import initialize, { getHeaderLabels } from './initialize';
import { serviceTemplateIcon } from './utils';

// Parent links repeat template names, so a row is found by its checkbox.
const getRowOf = (id: number): HTMLElement =>
  screen
    .getByLabelText(`Select row ${id}`)
    .closest('[role="row"]') as HTMLElement;

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getAllServiceTemplates');
  await screen.findByText('generic-service-custom');
};

export default () => {
  describe('Columns: ', () => {
    it('displays the columns of the listing, in order, without host or status', async () => {
      await initializeListing();

      expect(getHeaderLabels()).toEqual([
        labelName,
        labelAlias,
        labelScheduling,
        labelTemplate,
        labelActions
      ]);
      expect(screen.queryByText(labelEnableDisable)).not.toBeInTheDocument();
    });

    it('displays the alias, or nothing when the template has none', async () => {
      await initializeListing();

      expect(within(getRowOf(1)).getByText('Generic service')).toBeVisible();
      expect(within(getRowOf(3)).getByText('Cpu')).toBeVisible();
    });

    it('renders the icon returned by the API, else the default service icon', async () => {
      await initializeListing();

      // The image replaces its placeholder once loaded.
      await waitFor(() =>
        expect(screen.getByTestId('centreon.png')).toHaveAttribute(
          'src',
          serviceTemplateIcon
        )
      );

      expect(
        within(getRowOf(2)).getByTestId('ServiceIcon')
      ).toBeInTheDocument();
      expect(
        within(getRowOf(3)).getByTestId('ServiceIcon')
      ).toBeInTheDocument();
      expect(within(getRowOf(1)).queryByTestId('ServiceIcon')).toBeNull();
    });

    it('shows the normal and retry intervals in minutes, `-` when unset', async () => {
      await initializeListing();

      expect(within(getRowOf(1)).getByText('5 min / 1 min')).toBeVisible();
      expect(within(getRowOf(2)).getByText('- / -')).toBeVisible();
      expect(within(getRowOf(3)).getByText('3 min / -')).toBeVisible();
    });

    it('shows the intervals in seconds when they do not fall on a whole minute', async () => {
      await initializeListing({ intervalLength: 30 });

      expect(within(getRowOf(1)).getByText('150 sec / 30 sec')).toBeVisible();
      expect(within(getRowOf(3)).getByText('90 sec / -')).toBeVisible();
    });

    it('names the direct parent only, and nothing without one', async () => {
      await initializeListing();

      expect(
        within(getRowOf(1)).getByTestId('service-template-link_2')
      ).toHaveTextContent(/^generic-service$/);
      expect(
        getRowOf(2).querySelector('[data-testid^="service-template-link_"]')
      ).toBeNull();
    });

    it('links the parent to its own panel on this page, not the legacy form', async () => {
      await initializeListing();

      const link = within(getRowOf(3)).getByTestId('service-template-link_4');
      const href = new URL(
        link.getAttribute('href') as string,
        window.location.href
      );

      expect(href.pathname).toBe(window.location.pathname);
      expect(href.searchParams.get('id')).toBe('4');
      expect(href.searchParams.get('mode')).toBe('edit');
      expect(link.getAttribute('href')).not.toContain('main.php');
    });

    it('opens with the column selection kept in local storage', async () => {
      window.localStorage.setItem(
        'columns_service_templates',
        JSON.stringify(['name', 'template', 'actions'])
      );

      await initializeListing();

      expect(getHeaderLabels()).toEqual([
        labelName,
        labelTemplate,
        labelActions
      ]);
    });
  });
};
