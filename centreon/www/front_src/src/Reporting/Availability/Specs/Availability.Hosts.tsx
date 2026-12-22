import { interceptAPIRequest, Method, waitForRequest } from '@test-setup/api';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelAlerts,
  labelAverageService,
  labelDays,
  labelDaysLoadFailed,
  labelExportCsv,
  labelHost,
  labelLastMonth,
  labelMembersLoadFailed,
  labelReportingPeriod,
  labelReportLoadFailed,
  labelResourceNotFound,
  labelRetry,
  labelSearchByName,
  labelSelectAHost,
  labelServices,
  labelStatusBreakdown,
  labelUnavailableTime,
  labelYesterday
} from '../translatedLabels';
import initialize from './initialize';
import {
  days,
  hostId,
  hostReport,
  hostServices,
  serviceId,
  xssName
} from './utils';

const openHostReport = async (): Promise<void> => {
  initialize({ page: 'hosts', query: `?host=${hostId}` });

  const { request } = await waitForRequest('@getReport');
  expect(request.url.pathname).toMatch(
    /\/api\/reporting\/availability\/hosts\/14$/
  );
  expect(request.url.search).toBe('?period=yesterday');
  await screen.findByRole('heading', { name: 'web-01' });
};

const rowOf = (table: HTMLElement, status: string): Array<string> => {
  const header = within(table).getByRole('rowheader', { name: status });
  const row = header.closest('tr');
  if (row === null) {
    throw new Error(`No row for ${status}`);
  }

  return within(row)
    .getAllByRole('cell')
    .map((cell) => cell.textContent ?? '');
};

export default () => {
  describe('Hosts: ', () => {
    it('asks for a host, among those the user may report on', async () => {
      initialize({ page: 'hosts' });

      expect(await screen.findByText(labelSelectAHost)).toBeVisible();
      await userEvent.click(screen.getByRole('combobox', { name: labelHost }));

      const { request } = await waitForRequest('@getHostPicker');
      expect(request.url.searchParams.get('page')).toBe('1');
      expect(
        await screen.findByRole('option', { name: 'web-02' })
      ).toBeVisible();
      await userEvent.click(screen.getByRole('option', { name: 'web-01' }));

      const { request: reportRequest } = await waitForRequest('@getReport');
      expect(reportRequest.url.pathname).toMatch(/\/hosts\/14$/);
      expect(
        await screen.findByRole('heading', { name: 'web-01' })
      ).toBeVisible();
    });

    it('shows the figures of the legacy page for the host of the URL', async () => {
      await openHostReport();

      const table = screen.getByRole('table', { name: labelStatusBreakdown });
      expect(rowOf(table, 'Up')).toEqual([
        '2d 10h 13m 20s',
        '34.66%',
        '95.45%',
        '1'
      ]);
      expect(rowOf(table, 'Down')).toEqual([
        '1h 46m 40s',
        '1.06%',
        '2.91%',
        '2'
      ]);
      expect(rowOf(table, 'Scheduled downtime')).toEqual([
        '10h',
        '5.95%',
        '',
        ''
      ]);
      expect(rowOf(table, 'Undetermined')).toEqual(['4d 1h', '57.74%', '', '']);
      expect(
        within(table).getByRole('rowheader', { name: 'Total' }).closest('tr')
      ).toHaveTextContent('4');
      expect(
        screen.getByText(/November 2, 2026 to November 8, 2026/)
      ).toBeVisible();
      expect(
        screen.getByText(/Days counted in the UTC time zone/)
      ).toBeVisible();
    });

    it('scrolls down to the end of a report longer than the page', async () => {
      await openHostReport();

      const days = await screen.findByRole('region', { name: labelDays });
      const scrollable = (element: HTMLElement | null): HTMLElement | null => {
        if (element === null) {
          return null;
        }
        const { overflowY } = window.getComputedStyle(element);

        return ['auto', 'scroll'].includes(overflowY)
          ? element
          : scrollable(element.parentElement);
      };
      const container = scrollable(days);

      expect(container).not.toBeNull();
      expect(container?.scrollHeight).toBeGreaterThan(
        container?.clientHeight ?? 0
      );
    });

    it('averages the services of the host', async () => {
      await openHostReport();

      const average = screen.getByRole('region', { name: labelAverageService });
      expect(
        within(average).getByText('The average of the 3 services of the host')
      ).toBeVisible();
      expect(within(average).getByText('9.17%')).toBeVisible();
    });

    it('lists the services, each linking to its report over the same period', async () => {
      await openHostReport();

      const services = screen.getByRole('region', { name: labelServices });
      const link = await within(services).findByRole('link', { name: 'Ping' });
      expect(link).toHaveAttribute(
        'href',
        `/reporting/availability/services?host=${hostId}&service=${serviceId}&period=yesterday`
      );
      // a name is text, never markup
      expect(
        within(services).getByRole('link', { name: xssName })
      ).toBeVisible();
      expect(document.querySelector('img[src="x"]')).toBeNull();
    });

    it('sorts and filters the services through the API', async () => {
      await openHostReport();
      const services = screen.getByRole('region', { name: labelServices });
      await waitForRequest('@getHostServices');

      await userEvent.click(within(services).getByLabelText('Column Critical'));
      const { request: sorted } = await waitForRequest('@getHostServices');
      expect(sorted.url.searchParams.get('sort[critical]')).toBe('desc');
      expect(sorted.url.searchParams.get('page')).toBe('1');

      await userEvent.click(
        within(services).getByLabelText('Column Availability')
      );
      const { request: byAvailability } =
        await waitForRequest('@getHostServices');
      expect(byAvailability.url.searchParams.get('sort[availability]')).toBe(
        'desc'
      );

      await userEvent.type(
        within(services).getByRole('textbox', { name: labelSearchByName }),
        'pi'
      );
      const { request: filtered } = await waitForRequest('@getHostServices');
      expect(filtered.url.searchParams.get('name[lk]')).toBe('pi');
      expect(filtered.url.searchParams.get('period')).toBe('yesterday');
    });

    it('leads with the availability and the key figures', async () => {
      await openHostReport();

      const summary = screen.getByRole('region', { name: 'web-01' });
      // up for 95.45% of the known time, once in the ring, once in the table
      expect(within(summary).getAllByText('95.45%')).toHaveLength(2);
      const figureOf = (label: string): string | null | undefined =>
        within(summary)
          .getByText(label, { selector: 'dt' })
          .parentElement?.textContent?.replace(label, '');
      expect(figureOf(labelUnavailableTime)).toBe(
        '2h 46m4.55% of the known time'
      );
      expect(figureOf(labelAlerts)).toBe('4');
      expect(figureOf('Undetermined')).toBe('4d 1h57.74% of the period');
    });

    it('shows each day of the period, archived or not', async () => {
      await openHostReport();

      const days = await screen.findByRole('region', { name: labelDays });
      expect(
        await within(days).findByRole('button', {
          name: 'Nov 2, 2026: availability 92.59%, alerts: 3'
        })
      ).toBeVisible();
      expect(
        within(days).getByRole('button', {
          name: 'Nov 3, 2026: availability 100%, alerts: 0'
        })
      ).toBeVisible();
      expect(within(days).getAllByRole('button')).toHaveLength(2);
      expect(
        within(days).getByRole('img', { name: 'Nov 8, 2026: not reported' })
      ).toBeVisible();
    });

    it('moves from a day to another with the arrow keys, and reports on the one selected', async () => {
      await openHostReport();
      const days = await screen.findByRole('region', { name: labelDays });
      const first = await within(days).findByRole('button', { name: /Nov 2/ });
      const second = within(days).getByRole('button', { name: /Nov 3/ });
      expect(second).toHaveAttribute('tabindex', '-1');

      act(() => first.focus());
      await userEvent.keyboard('{ArrowRight}');
      expect(second).toHaveFocus();
      expect(second).toHaveAttribute('tabindex', '0');
      expect(first).toHaveAttribute('tabindex', '-1');

      await userEvent.keyboard('{Enter}');
      const { request } = await waitForRequest('@getReport');
      expect(request.url.search).toBe('?start=2026-11-03&end=2026-11-03');
    });

    it('never shows the figures of a resource for another one', async () => {
      await openHostReport();
      await screen.findByRole('link', { name: 'Ping' });
      // the answer never comes
      interceptAPIRequest({
        alias: 'getOtherReport',
        delay: 60_000,
        method: Method.GET,
        path: '**/api/reporting/availability/hosts/15',
        response: {}
      });

      await userEvent.click(screen.getByRole('combobox', { name: labelHost }));
      await userEvent.click(
        await screen.findByRole('option', { name: 'web-02' })
      );

      await waitFor(() =>
        expect(screen.queryByRole('heading', { name: 'web-01' })).toBeNull()
      );
      expect(screen.queryByText('95.45%')).toBeNull();
      expect(screen.getByRole('combobox', { name: labelHost })).toHaveValue(
        'web-02'
      );
    });

    it('never shows the figures of a period for another one', async () => {
      await openHostReport();
      // the answer never comes
      interceptAPIRequest({
        alias: 'getOtherReport',
        delay: 60_000,
        method: Method.GET,
        path: `**/api/reporting/availability/hosts/${hostId}`,
        response: {}
      });

      await userEvent.click(
        screen.getByRole('combobox', { name: labelReportingPeriod })
      );
      await userEvent.click(
        await screen.findByRole('option', { name: labelLastMonth })
      );

      await waitFor(() => expect(screen.queryByText('95.45%')).toBeNull());
      expect(screen.getByRole('combobox', { name: labelHost })).toHaveValue(
        'web-01'
      );
    });

    it('goes back to the previous report with the browser', async () => {
      await openHostReport();
      await userEvent.click(
        screen.getByRole('combobox', { name: labelReportingPeriod })
      );
      await userEvent.click(
        await screen.findByRole('option', { name: labelLastMonth })
      );
      await waitFor(() =>
        expect(window.location.search).toContain('period=last_month')
      );

      act(() => window.history.back());

      await waitFor(() =>
        expect(
          screen.getByRole('combobox', { name: labelReportingPeriod })
        ).toHaveTextContent(labelYesterday)
      );
    });

    it('returns to the first page of the services once they are sorted', async () => {
      initialize({ page: 'hosts', query: `?host=${hostId}` });
      interceptAPIRequest({
        alias: 'getHostServices',
        method: Method.GET,
        path: `**/api/reporting/availability/hosts/${hostId}/services`,
        response: { ...hostServices, totalItems: 24 }
      });
      const services = await screen.findByRole('region', {
        name: labelServices
      });
      await within(services).findByRole('link', { name: 'Ping' });
      await waitForRequest('@getHostServices');

      await userEvent.click(within(services).getByLabelText('Next page'));
      const { request: second } = await waitForRequest('@getHostServices');
      expect(second.url.searchParams.get('page')).toBe('2');

      await userEvent.click(within(services).getByLabelText('Column Critical'));
      const { request: sorted } = await waitForRequest('@getHostServices');
      expect(sorted.url.searchParams.get('sort[critical]')).toBe('desc');
      expect(sorted.url.searchParams.get('page')).toBe('1');
    });

    it('keeps the filter of the services once they are sorted', async () => {
      initialize({ page: 'hosts', query: `?host=${hostId}` });
      await screen.findByRole('link', { name: 'Ping' });
      await waitForRequest('@getHostServices');

      await userEvent.type(
        screen.getByRole('textbox', { name: labelSearchByName }),
        'pin'
      );
      const { request: filtered } = await waitForRequest('@getHostServices');
      expect(filtered.url.search).toContain('pin');

      await userEvent.click(screen.getByLabelText('Column Critical'));
      const { request: sorted } = await waitForRequest('@getHostServices');
      expect(sorted.url.search).toContain('pin');
    });

    it('shows the current month whole, its days to come empty', async () => {
      initialize({ page: 'hosts', query: `?host=${hostId}&period=this_month` });
      interceptAPIRequest({
        alias: 'getReport',
        method: Method.GET,
        path: `**/api/reporting/availability/hosts/${hostId}`,
        response: {
          ...hostReport,
          period: {
            ...hostReport.period,
            end: '2026-11-09T00:00:00+00:00',
            preset: 'this_month',
            start: '2026-11-01T00:00:00+00:00'
          }
        }
      });

      const chart = await screen.findByRole('region', { name: labelDays });
      expect(
        await within(chart).findByRole('img', {
          name: 'Nov 8, 2026: not reported'
        })
      ).toBeVisible();
      expect(
        within(chart).getByRole('img', {
          name: 'Nov 30, 2026: not reported yet'
        })
      ).toBeVisible();
      expect(
        within(chart).getAllByRole('img', { name: /: not reported yet$/ })
      ).toHaveLength(22);
    });

    it('shows the current month whole from its first day over', async () => {
      initialize({ page: 'hosts', query: `?host=${hostId}&period=this_month` });
      interceptAPIRequest({
        alias: 'getReport',
        method: Method.GET,
        path: `**/api/reporting/availability/hosts/${hostId}`,
        response: {
          ...hostReport,
          period: {
            ...hostReport.period,
            end: '2026-11-02T00:00:00+00:00',
            preset: 'this_month',
            start: '2026-11-01T00:00:00+00:00'
          }
        }
      });

      const chart = await screen.findByRole('region', { name: labelDays });
      expect(
        await within(chart).findByRole('img', {
          name: 'Nov 30, 2026: not reported yet'
        })
      ).toBeVisible();
    });

    it('shows the days once a retry succeeds', async () => {
      initialize({
        page: 'hosts',
        partsStatus: 500,
        query: `?host=${hostId}`
      });
      await screen.findByText(labelDaysLoadFailed);
      interceptAPIRequest({
        alias: 'getDays',
        method: Method.GET,
        path: `**/api/reporting/availability/hosts/${hostId}/days`,
        response: days
      });

      await userEvent.click(
        screen.getAllByRole('button', { name: labelRetry })[0]
      );

      expect(
        await screen.findByRole('button', { name: /^Nov 2, 2026/ })
      ).toBeVisible();
      expect(screen.queryByText(labelDaysLoadFailed)).toBeNull();
    });

    it('shows a status too short for its rounded share', async () => {
      const lasted = (duration: number) => (status: { status: string }) =>
        ['down', 'critical'].includes(status.status)
          ? { ...status, duration, percentage: 0 }
          : status;
      initialize({ page: 'hosts', query: `?host=${hostId}` });
      interceptAPIRequest({
        alias: 'getReport',
        method: Method.GET,
        path: `**/api/reporting/availability/hosts/${hostId}`,
        response: {
          ...hostReport,
          services: {
            ...hostReport.services,
            statuses: hostReport.services.statuses.map(lasted(60))
          },
          statuses: hostReport.statuses.map(lasted(60))
        }
      });

      // in the ring, then in the bar
      expect(
        await screen.findByText('Down 0%', { selector: 'title' })
      ).toBeInTheDocument();
      expect(screen.getByTitle('Critical 0%')).toBeInTheDocument();
    });

    it('skips the days not archived, and stops at both ends', async () => {
      const [monday, tuesday] = days.member;
      initialize({ page: 'hosts', query: `?host=${hostId}` });
      interceptAPIRequest({
        alias: 'getDays',
        method: Method.GET,
        path: `**/api/reporting/availability/hosts/${hostId}/days`,
        response: {
          ...days,
          member: [
            monday,
            { ...tuesday, date: '2026-11-05' },
            { ...tuesday, date: '2026-11-07' }
          ]
        }
      });
      const first = await screen.findByRole('button', { name: /^Nov 2/ });
      const middle = screen.getByRole('button', { name: /^Nov 5/ });
      const last = screen.getByRole('button', { name: /^Nov 7/ });

      act(() => first.focus());
      await userEvent.keyboard('{ArrowLeft}');
      expect(first).toHaveFocus();
      await userEvent.keyboard('{ArrowRight}');
      expect(middle).toHaveFocus();
      // back in the browser, not to the previous day
      await userEvent.keyboard('{Alt>}{ArrowLeft}{/Alt}');
      expect(middle).toHaveFocus();
      await userEvent.keyboard('{End}');
      expect(last).toHaveFocus();
      await userEvent.keyboard('{ArrowRight}');
      expect(last).toHaveFocus();
      await userEvent.keyboard('{Home}');
      expect(first).toHaveFocus();
    });

    it('writes the time zone of the platform as is', async () => {
      initialize({
        page: 'hosts',
        platformTimezone: 'Europe/Paris',
        query: `?host=${hostId}`
      });

      expect(
        await screen.findByText(/Days counted in the Europe\/Paris time zone/)
      ).toBeVisible();
    });

    it('leaves the days out of the report of a single day', async () => {
      initialize({
        page: 'hosts',
        periodEnd: '2026-11-03T00:00:00+00:00',
        query: `?host=${hostId}`
      });

      expect(await screen.findByText(/^November 2, 2026 ·/)).toBeVisible();
      await screen.findByRole('link', { name: 'Ping' });
      expect(screen.queryByRole('region', { name: labelDays })).toBeNull();
    });

    it('offers to retry the days and the services that failed to load', async () => {
      initialize({
        page: 'hosts',
        partsStatus: 500,
        query: `?host=${hostId}`
      });

      expect(await screen.findByText(labelDaysLoadFailed)).toBeVisible();
      expect(await screen.findByText(labelMembersLoadFailed)).toBeVisible();
      await waitForRequest('@getDays');
      await waitForRequest('@getHostServices');

      const [retryDays, retryServices] = screen.getAllByRole('button', {
        name: labelRetry
      });
      await userEvent.click(retryDays);
      expect((await waitForRequest('@getDays')).request.method).toBe('GET');
      await userEvent.click(retryServices);
      expect((await waitForRequest('@getHostServices')).request.method).toBe(
        'GET'
      );
    });

    it('downloads the report as CSV over the same period', async () => {
      await openHostReport();

      expect(
        screen.getByRole('link', { name: labelExportCsv })
      ).toHaveAttribute(
        'href',
        `./api/reporting/availability/hosts/${hostId}/export?period=yesterday`
      );
    });

    it('tells a host out of reach as an unknown one', async () => {
      initialize({
        page: 'hosts',
        query: `?host=${hostId}`,
        reportStatus: 404
      });

      expect(await screen.findByRole('alert')).toHaveTextContent(
        labelResourceNotFound
      );
    });

    it('offers to retry a report that failed to load', async () => {
      initialize({
        page: 'hosts',
        query: `?host=${hostId}`,
        reportStatus: 500
      });

      expect(await screen.findByRole('alert')).toHaveTextContent(
        labelReportLoadFailed
      );
      await userEvent.click(screen.getByRole('button', { name: labelRetry }));
      await waitForRequest('@getReport');
      await waitForRequest('@getReport');
    });
  });
};
