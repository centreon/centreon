import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelBackToHost,
  labelBackToHostGroup,
  labelDays,
  labelExportCsv,
  labelHost,
  labelReportLoadFailed,
  labelSelectAService,
  labelService
} from '../translatedLabels';
import initialize from './initialize';
import { hostGroupId, hostId, serviceId } from './utils';

export default () => {
  describe('Services: ', () => {
    it('asks for a host, then one of its services', async () => {
      initialize({ page: 'services' });

      expect(await screen.findByText(labelSelectAService)).toBeVisible();
      expect(
        screen.getByRole('combobox', { name: labelService })
      ).toBeDisabled();
    });

    it('keeps the host picked while its services are picked', async () => {
      initialize({ page: 'services' });

      await userEvent.click(screen.getByRole('combobox', { name: labelHost }));
      await waitForRequest('@getHostPicker');
      await userEvent.click(
        await screen.findByRole('option', { name: 'web-01' })
      );

      const serviceCombobox = screen.getByRole('combobox', {
        name: labelService
      });
      expect(serviceCombobox).toBeEnabled();
      expect(screen.getByRole('combobox', { name: labelHost })).toHaveValue(
        'web-01'
      );
      await userEvent.click(serviceCombobox);
      const { request } = await waitForRequest('@getHostServices');
      expect(request.url.searchParams.get('period')).toBe('yesterday');
      expect(await screen.findByRole('option', { name: 'Ping' })).toBeVisible();
    });

    it('names the host of the URL before any of its services is picked', async () => {
      initialize({
        allowedPages: ['services'],
        page: 'services',
        query: `?host=${hostId}`
      });

      await waitFor(() =>
        expect(screen.getByRole('combobox', { name: labelHost })).toHaveValue(
          'web-01'
        )
      );
    });

    it('still names the host when the report of its service fails', async () => {
      initialize({
        page: 'services',
        query: `?host=${hostId}&service=${serviceId}`,
        reportStatus: 500
      });

      expect(await screen.findByText(labelReportLoadFailed)).toBeVisible();
      await waitFor(() =>
        expect(screen.getByRole('combobox', { name: labelHost })).toHaveValue(
          'web-01'
        )
      );
    });

    it('forgets the service reported on once another host is picked', async () => {
      initialize({
        page: 'services',
        query: `?host=${hostId}&service=${serviceId}`
      });
      await screen.findByRole('heading', { name: 'web-01 / Ping' });

      await userEvent.click(screen.getByRole('combobox', { name: labelHost }));
      await userEvent.click(
        await screen.findByRole('option', { name: 'web-02' })
      );

      expect(await screen.findByText(labelSelectAService)).toBeVisible();
      expect(screen.getByRole('combobox', { name: labelHost })).toHaveValue(
        'web-02'
      );
      expect(screen.getByRole('combobox', { name: labelService })).toHaveValue(
        ''
      );
    });

    it('reports on the service of the host of the URL, with a way back to the host', async () => {
      initialize({
        page: 'services',
        query: `?host=${hostId}&service=${serviceId}&period=this_week`
      });

      const { request } = await waitForRequest('@getReport');
      expect(request.url.pathname).toMatch(/\/hosts\/14\/services\/26$/);
      expect(request.url.search).toBe('?period=this_week');
      expect(
        await screen.findByRole('heading', { name: 'web-01 / Ping' })
      ).toBeVisible();
      expect(screen.getByRole('combobox', { name: labelHost })).toHaveValue(
        'web-01'
      );
      expect(screen.getByRole('combobox', { name: labelService })).toHaveValue(
        'Ping'
      );
      expect(
        screen.getByRole('link', { name: labelBackToHost })
      ).toHaveAttribute(
        'href',
        `/reporting/availability/hosts?host=${hostId}&period=this_week`
      );
      expect(
        screen.getByRole('link', { name: labelExportCsv })
      ).toHaveAttribute(
        'href',
        `./api/reporting/availability/hosts/${hostId}/services/${serviceId}/export?period=this_week`
      );
      expect(
        await within(
          screen.getByRole('region', { name: labelDays })
        ).findAllByRole('button')
      ).toHaveLength(2);
    });

    it('goes back to the host group when the user may not open the host', async () => {
      initialize({
        allowedPages: ['services', 'hostGroups'],
        page: 'services',
        query: `?host=${hostId}&service=${serviceId}&hostGroup=${hostGroupId}`
      });

      expect(
        await screen.findByRole('link', { name: labelBackToHostGroup })
      ).toHaveAttribute(
        'href',
        `/reporting/availability/host-groups?hostGroup=${hostGroupId}&period=yesterday`
      );
    });

    it('links back to the host only when the user may open its page', async () => {
      initialize({
        allowedPages: ['services'],
        page: 'services',
        query: `?host=${hostId}&service=${serviceId}`
      });

      await screen.findByRole('heading', { name: 'web-01 / Ping' });
      expect(screen.queryByRole('link', { name: labelBackToHost })).toBeNull();
    });
  });
};
