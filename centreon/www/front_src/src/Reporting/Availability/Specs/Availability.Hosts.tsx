import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelAverageService,
  labelDays,
  labelExportCsv,
  labelHost,
  labelReportLoadFailed,
  labelResourceNotFound,
  labelRetry,
  labelSearchByName,
  labelSelectAHost,
  labelServices,
  labelStatusBreakdown
} from '../translatedLabels';
import initialize from './initialize';
import { hostId, serviceId, xssName } from './utils';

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
      expect(within(average).getByText(/OK\s*9\.17%/)).toBeVisible();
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

      await userEvent.type(
        within(services).getByRole('textbox', { name: labelSearchByName }),
        'pi'
      );
      const { request: filtered } = await waitForRequest('@getHostServices');
      expect(filtered.url.searchParams.get('name[lk]')).toBe('pi');
      expect(filtered.url.searchParams.get('period')).toBe('yesterday');
    });

    it('shows each archived day with its availability and alerts', async () => {
      await openHostReport();

      const strip = screen.getByRole('region', { name: labelDays });
      expect(
        await within(strip).findByRole('img', {
          name: /Nov 2, 2026: 92\.59%, Alerts 3/
        })
      ).toBeVisible();
      expect(
        within(strip).getByRole('img', { name: /Nov 3, 2026: 100%, Alerts 0/ })
      ).toBeVisible();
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
