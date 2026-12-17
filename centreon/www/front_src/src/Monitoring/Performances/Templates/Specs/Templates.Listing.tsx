import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { panelDataTestIds } from '../../../../Configuration/ConfigurationBase/Panel/dataTestIds';
import {
  labelCurves,
  labelDefault,
  labelTemplates,
  labelVirtualMetrics
} from '../../shared/translatedLabels';
import {
  labelAddTemplate,
  labelBase,
  labelTemplatesDescription,
  labelUnused,
  labelWelcomeToTemplates
} from '../translatedLabels';
import initialize, { initializeListing } from './initialize';

const getRow = (name: string): HTMLElement =>
  screen.getByText(name).closest('[role="row"]') as HTMLElement;

export default () => {
  describe('Listing: ', () => {
    it('reads the templates from API Platform, sorted by name', async () => {
      initialize();

      // The intercept glob matches the legacy base too, so assert the URL.
      const { request } = await waitForRequest('@getTemplates');

      expect(request.url.pathname).toContain(
        '/api/configuration/graph_templates'
      );
      expect(request.url.pathname).not.toContain('/api/latest');
      expect(request.url.searchParams.get('page')).toBe('1');
      expect(request.url.searchParams.get('itemsPerPage')).toBe('10');
      expect(request.url.searchParams.get('sort[name]')).toBe('asc');
    });

    it('shows the page title, its description and the performance pages next to it', async () => {
      await initializeListing();

      expect(screen.getByLabelText('page header title')).toHaveTextContent(
        labelTemplates
      );
      expect(screen.getByText(labelTemplatesDescription)).toBeVisible();
      expect(
        screen.getByRole('link', { name: labelTemplates })
      ).toHaveAttribute('href', '/monitoring/performances/templates');
      expect(screen.getByRole('link', { name: labelCurves })).toHaveAttribute(
        'href',
        '/monitoring/performances/curves'
      );
      expect(
        screen.getByRole('link', { name: labelVirtualMetrics })
      ).toHaveAttribute('href', '/main.php?p=20408');
    });

    it('shows the base, the minimum value and what uses each template', async () => {
      await initializeListing();

      const storageRow = getRow('Storage');

      expect(within(storageRow).getByText('1024')).toBeVisible();
      // Zero is a minimum value, not an empty one.
      expect(within(storageRow).getByText('0')).toBeVisible();
      expect(
        within(storageRow).getByText('12 services · 1 meta service')
      ).toBeVisible();

      const temperatureRow = getRow('Temperature');

      expect(within(temperatureRow).getByText('1000')).toBeVisible();
      expect(within(temperatureRow).getByText('-40.5')).toBeVisible();
      expect(within(temperatureRow).getByText(labelUnused)).toBeVisible();

      expect(
        within(getRow('Default_Performance')).getByText(
          '120 services · 3 commands'
        )
      ).toBeVisible();
    });

    it('marks the default template, and only it', async () => {
      await initializeListing();

      expect(
        within(getRow('Default_Performance')).getByText(labelDefault)
      ).toBeVisible();
      expect(
        within(getRow('Storage')).queryByText(labelDefault)
      ).not.toBeInTheDocument();
    });

    it('searches the templates by name, with no other filter to offer', async () => {
      await initializeListing();

      expect(screen.queryByTestId('TuneIcon')).not.toBeInTheDocument();

      await userEvent.type(screen.getByPlaceholderText('Search'), 'stor');

      await waitFor(() =>
        expect(
          getRequestCalls('@getTemplates').some(
            ({ request }) => request.url.searchParams.get('name[lk]') === 'stor'
          )
        ).toBe(true)
      );
    });

    it('sorts the templates by base', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText(`Column ${labelBase}`));

      await waitFor(() =>
        expect(
          getRequestCalls('@getTemplates')
            .at(-1)
            ?.request.url.searchParams.has('sort[base]')
        ).toBe(true)
      );
    });

    it('welcomes a user with no template yet and offers to add the first one', async () => {
      initialize({ isEmpty: true });

      expect(await screen.findByText(labelWelcomeToTemplates)).toBeVisible();

      await userEvent.click(screen.getByText(labelAddTemplate));

      expect(
        await screen.findByTestId(panelDataTestIds.header)
      ).toHaveTextContent(labelAddTemplate);
    });
  });
};
