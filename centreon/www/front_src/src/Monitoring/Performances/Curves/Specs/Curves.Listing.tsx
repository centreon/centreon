import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import i18next from 'i18next';

import { panelDataTestIds } from '../../../../Configuration/ConfigurationBase/Panel/dataTestIds';
import {
  labelCurves,
  labelDefault,
  labelTemplates,
  labelVirtualMetrics
} from '../../shared/translatedLabels';
import {
  labelAddCurve,
  labelAllServices,
  labelCurvesDescription,
  labelFilled,
  labelInverted,
  labelMetricName,
  labelRandomColor,
  labelStackedAt,
  labelWelcomeToCurves,
  labelWildcard
} from '../translatedLabels';
import initialize, { initializeListing } from './initialize';

const getRow = (name: string): HTMLElement =>
  screen.getByText(name).closest('[role="row"]') as HTMLElement;

export default () => {
  describe('Listing: ', () => {
    it('reads the curves from API Platform, sorted by name', async () => {
      initialize();

      // The intercept glob matches the legacy base too, so assert the URL.
      const { request } = await waitForRequest('@getCurves');

      expect(request.url.pathname).toContain('/api/configuration/graph_curves');
      expect(request.url.pathname).not.toContain('/api/latest');
      expect(request.url.searchParams.get('page')).toBe('1');
      expect(request.url.searchParams.get('itemsPerPage')).toBe('10');
      expect(request.url.searchParams.get('sort[name]')).toBe('asc');
    });

    it('shows the page title, its description and the performance pages next to it', async () => {
      await initializeListing();

      expect(screen.getByLabelText('page header title')).toHaveTextContent(
        labelCurves
      );
      expect(screen.getByText(labelCurvesDescription)).toBeVisible();
      expect(
        screen.getByRole('link', { name: labelTemplates })
      ).toHaveAttribute('href', '/monitoring/performances/templates');
      expect(
        screen.getByRole('link', { name: labelVirtualMetrics })
      ).toHaveAttribute('href', '/main.php?p=20408');
    });

    it('shows each curve with its metric, scope and legend', async () => {
      await initializeListing();

      const serviceRow = getRow('Traffic in');

      expect(
        within(serviceRow).getByText('router-01 / Interfaces')
      ).toBeVisible();
      expect(within(serviceRow).getByText('Inbound')).toBeVisible();
      // The metric name in monospace, its wildcard set apart.
      expect(
        within(serviceRow).getByText('traffic_in').closest('span')
      ).toHaveClass('font-mono');
      expect(
        within(serviceRow).getByLabelText(labelWildcard)
      ).toHaveTextContent('*');

      expect(
        within(getRow('Packet loss')).getByText(labelAllServices)
      ).toBeVisible();
      expect(within(getRow('Packet loss')).getByText('Loss')).toBeVisible();
    });

    it('marks the default curve, and only it', async () => {
      await initializeListing();

      expect(within(getRow('Fallback')).getByText(labelDefault)).toBeVisible();
      expect(
        within(getRow('Traffic in')).queryByText(labelDefault)
      ).not.toBeInTheDocument();
    });

    it('shows how each curve is drawn', async () => {
      await initializeListing();

      // A manual colour is named, a random one says so.
      expect(
        within(getRow('Fallback')).getByLabelText('#2B7BE4')
      ).toBeVisible();
      expect(
        within(getRow('Packet loss')).getByLabelText(labelRandomColor)
      ).toBeVisible();

      const serviceRow = getRow('Traffic in');

      expect(within(serviceRow).getByLabelText(labelFilled)).toBeVisible();
      expect(
        within(serviceRow).getByLabelText(
          i18next.t(labelStackedAt, { order: 2 })
        )
      ).toBeVisible();
      expect(
        within(serviceRow).queryByLabelText(labelInverted)
      ).not.toBeInTheDocument();
      expect(
        within(getRow('Packet loss')).getByLabelText(labelInverted)
      ).toBeVisible();
    });

    it('searches the curves by name', async () => {
      await initializeListing();

      await userEvent.type(screen.getByPlaceholderText('Search'), 'traffic');

      await waitFor(() =>
        expect(
          getRequestCalls('@getCurves').some(
            ({ request }) =>
              request.url.searchParams.get('name[lk]') === 'traffic'
          )
        ).toBe(true)
      );
    });

    it('sorts the curves by metric name', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText(`Column ${labelMetricName}`));

      await waitFor(() =>
        expect(
          getRequestCalls('@getCurves')
            .at(-1)
            ?.request.url.searchParams.has('sort[metric_name]')
        ).toBe(true)
      );
    });

    it('welcomes a user with no curve yet and offers to add the first one', async () => {
      initialize({ isEmpty: true });

      expect(await screen.findByText(labelWelcomeToCurves)).toBeVisible();

      await userEvent.click(screen.getByText(labelAddCurve));

      expect(
        await screen.findByTestId(panelDataTestIds.header)
      ).toHaveTextContent(labelAddCurve);
    });
  });
};
