import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelBackToHost,
  labelBackToHostGroup,
  labelBackToServiceGroup,
  labelHostGroup,
  labelHosts,
  labelLastMonth,
  labelReportingPeriod,
  labelServices
} from '../translatedLabels';
import initialize from './initialize';
import { hostGroupId, hostId, serviceGroupId, serviceId } from './utils';

export default () => {
  describe('Groups: ', () => {
    it('reports on the average host of the host group, its hosts linking to their report', async () => {
      initialize({
        page: 'hostGroups',
        query: `?hostGroup=${hostGroupId}&period=last_7_days`
      });

      const { request } = await waitForRequest('@getReport');
      expect(request.url.pathname).toMatch(/\/host_groups\/3$/);
      expect(
        await screen.findByRole('heading', { name: 'hg-web' })
      ).toBeVisible();
      expect(screen.getByText(/The average of 2 members/)).toBeVisible();

      const hosts = screen.getByRole('region', { name: labelHosts });
      expect(
        await within(hosts).findByRole('link', { name: 'web-01' })
      ).toHaveAttribute(
        'href',
        `/reporting/availability/hosts?host=${hostId}&hostGroup=${hostGroupId}&period=last_7_days`
      );
      expect(
        within(hosts).getByLabelText('Availability of web-02')
      ).toBeVisible();
    });

    it('pages the hosts through the API', async () => {
      initialize({ page: 'hostGroups', query: `?hostGroup=${hostGroupId}` });
      const { request } = await waitForRequest('@getHostGroupHosts');
      expect(request.url.searchParams.get('itemsPerPage')).toBe('10');
      await screen.findByRole('link', { name: 'web-01' });

      await userEvent.click(screen.getByLabelText('Next page'));

      const { request: next } = await waitForRequest('@getHostGroupHosts');
      expect(next.url.searchParams.get('page')).toBe('2');
    });

    it('lists the host groups the user may report on', async () => {
      initialize({ page: 'hostGroups' });

      await userEvent.click(
        screen.getByRole('combobox', { name: labelHostGroup })
      );
      await waitForRequest('@getHostGroupPicker');
      expect(
        await screen.findByRole('option', { name: 'hg-web' })
      ).toBeVisible();
    });

    it('lists the services of the service group with their host', async () => {
      initialize({
        page: 'serviceGroups',
        query: `?serviceGroup=${serviceGroupId}`
      });

      expect(
        await screen.findByRole('heading', { name: 'sg-main' })
      ).toBeVisible();
      const services = screen.getByRole('region', { name: labelServices });
      expect(await within(services).findByText('db-01')).toBeVisible();
      expect(
        within(services).getByRole('link', { name: 'Ping' })
      ).toHaveAttribute(
        'href',
        `/reporting/availability/services?host=${hostId}&service=${serviceId}&serviceGroup=${serviceGroupId}&period=yesterday`
      );
    });

    it('goes down from the host group to a service, then back up over the period picked on the way', async () => {
      initialize({
        page: 'hostGroups',
        query: `?hostGroup=${hostGroupId}&period=last_7_days`
      });
      await screen.findByRole('link', { name: 'web-01' });
      expect(screen.queryByRole('link', { name: /^Back/ })).toBeNull();
      await userEvent.click(screen.getByLabelText('Next page'));
      await waitFor(() =>
        expect(screen.getByLabelText('Previous page')).toBeEnabled()
      );

      await userEvent.click(
        await screen.findByRole('link', { name: 'web-01' })
      );
      await userEvent.click(await screen.findByRole('link', { name: 'Ping' }));
      await screen.findByRole('heading', { name: 'web-01 / Ping' });
      await userEvent.click(
        screen.getByRole('combobox', { name: labelReportingPeriod })
      );
      await userEvent.click(
        await screen.findByRole('option', { name: labelLastMonth })
      );

      await userEvent.click(
        await screen.findByRole('link', { name: labelBackToHost })
      );
      expect(
        await screen.findByRole('heading', { name: 'web-01' })
      ).toBeVisible();
      expect(window.location.search).toBe(
        `?host=${hostId}&hostGroup=${hostGroupId}&period=last_month`
      );

      await userEvent.click(
        screen.getByRole('link', { name: labelBackToHostGroup })
      );
      expect(
        await screen.findByRole('heading', { name: 'hg-web' })
      ).toBeVisible();
      expect(window.location.search).toBe(
        `?hostGroup=${hostGroupId}&period=last_month`
      );
      // the listing is found on the page it was left on
      expect(await screen.findByLabelText('Previous page')).toBeEnabled();
    });

    it('goes back to the service group a service was opened from', async () => {
      initialize({
        page: 'services',
        query: `?host=${hostId}&service=${serviceId}&serviceGroup=${serviceGroupId}`
      });

      expect(
        await screen.findByRole('link', { name: labelBackToServiceGroup })
      ).toHaveAttribute(
        'href',
        `/reporting/availability/service-groups?serviceGroup=${serviceGroupId}&period=yesterday`
      );
    });

    it('names the members without linking them when the user may not open their page', async () => {
      initialize({
        allowedPages: ['serviceGroups'],
        page: 'serviceGroups',
        query: `?serviceGroup=${serviceGroupId}`
      });

      const services = await screen.findByRole('region', {
        name: labelServices
      });
      expect(await within(services).findByText('Load')).toBeVisible();
      expect(within(services).queryByRole('link')).toBeNull();
    });
  });
};
