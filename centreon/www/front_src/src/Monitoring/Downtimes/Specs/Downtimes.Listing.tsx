import {
  getRequestCalls,
  interceptAPIRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import dayjs from 'dayjs';
import timezonePlugin from 'dayjs/plugin/timezone';
import utcPlugin from 'dayjs/plugin/utc';

import {
  labelActions,
  labelAuthor,
  labelClearFilters,
  labelEntryTime,
  labelFilters,
  labelHost,
  labelMetaService,
  labelRefresh,
  labelRetry,
  labelSearch,
  labelService,
  labelServices
} from '../../shared/translatedLabels';
import { downtimesEndpoint } from '../api/endpoints';
import {
  labelCancelDowntime,
  labelCancelled,
  labelDowntimes,
  labelDowntimesDescription,
  labelDuration,
  labelEnd,
  labelFinished,
  labelFixed,
  labelFlexible,
  labelFlexibleDescription,
  labelFromRecurrentSchedule,
  labelInProgress,
  labelInProgressDescription,
  labelLoadFailed,
  labelLoadingFailed,
  labelNoDowntime,
  labelOneOffOnly,
  labelRecurrent,
  labelScheduleDowntime,
  labelScheduled,
  labelShowPastDowntimes,
  labelStart,
  labelStatus,
  labelType
} from '../translatedLabels';
import initialize from './initialize';
import {
  downtimesResponse,
  fixtureDates,
  odditiesResponse,
  xssComment
} from './utils';

dayjs.extend(utcPlugin);
dayjs.extend(timezonePlugin);

// A date as a cell shows it, in a time zone.
const inZone = (date: string, timezone: string): string =>
  dayjs(date).tz(timezone).format('MM/DD/YYYY h:mm A');

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<URL> => {
  initialize(props);

  const { request } = await waitForRequest('@getDowntimes');
  await screen.findByText('Disk replacement');

  return request.url;
};

const row = (text: string): HTMLElement =>
  screen.getByText(text).closest('[role="row"]') as HTMLElement;

const header = (label: string): Element =>
  within(screen.getByRole('table'))
    .getByText(label)
    .closest('.MuiTableCell-root') as Element;

const centre = (element: Element): number => {
  const { left, right } = element.getBoundingClientRect();

  return (left + right) / 2;
};

export default () => {
  describe('Listing: ', () => {
    it('asks for the active downtimes, latest start first', async () => {
      const url = await initializeListing();

      expect(url.pathname).toMatch(/\/api\/monitoring\/downtimes$/);
      expect(url.searchParams.get('sort[start_time]')).toBe('desc');
      expect(url.searchParams.get('page')).toBe('1');
      expect(url.searchParams.get('itemsPerPage')).toBe('30');
      expect(url.searchParams.get('status')).toBe('scheduled,in_progress');
      expect(url.searchParams.has('search')).toBe(false);
      expect(url.searchParams.has('type')).toBe(false);
      expect(url.searchParams.has('recurrent')).toBe(false);
    });

    it('explains what a downtime is next to the title', async () => {
      await initializeListing();

      expect(screen.getByText(labelDowntimes)).toBeInTheDocument();
      expect(screen.getByText(labelDowntimesDescription)).toBeInTheDocument();
    });

    it('shows each downtime with its resource, status, type and author', async () => {
      await initializeListing();

      expect(screen.getAllByText('web-01')).toHaveLength(2);
      expect(screen.getByText('HTTP')).toBeInTheDocument();
      // A meta service reads as such, not as its technical host.
      expect(screen.getByText(labelMetaService)).toBeInTheDocument();
      expect(screen.getByText('Global latency')).toBeInTheDocument();
      expect(screen.queryByText('_Module_Meta')).not.toBeInTheDocument();

      expect(
        within(row('Disk replacement')).getByText(labelInProgress)
      ).toHaveAttribute('data-status', 'in_progress');
      expect(within(row('HTTP')).getByText(labelScheduled)).toHaveAttribute(
        'data-status',
        'scheduled'
      );
      expect(within(row('Upgrade')).getByText(labelFinished)).toHaveAttribute(
        'data-status',
        'finished'
      );
      expect(
        within(row('Postponed')).getByText(labelCancelled)
      ).toHaveAttribute('data-status', 'cancelled');
      expect(
        within(row('Disk replacement')).getByText(labelFixed)
      ).toHaveAttribute('data-fixed', 'true');
      expect(within(row('HTTP')).getByText(labelFlexible)).toHaveAttribute(
        'data-fixed',
        'false'
      );
      expect(
        within(row('Disk replacement')).getByText('AD')
      ).toBeInTheDocument();
      expect(within(row('Disk replacement')).getByTitle('admin')).toBeVisible();
    });

    it('gives a downtime under way the colours of the resources in downtime', async () => {
      await initializeListing();

      const inProgress = within(row('Disk replacement')).getByText(
        labelInProgress
      );
      const scheduled = within(row('HTTP')).getByText(labelScheduled);
      const finished = within(row('Upgrade')).getByText(labelFinished);

      expect(getComputedStyle(inProgress).backgroundColor).toBe(
        'rgb(229, 216, 243)'
      );
      expect(getComputedStyle(inProgress).color).toBe('rgb(81, 41, 128)');
      expect(getComputedStyle(scheduled).backgroundColor).not.toBe(
        getComputedStyle(inProgress).backgroundColor
      );
      // One over is only outlined.
      expect(getComputedStyle(finished).backgroundColor).toBe(
        'rgba(0, 0, 0, 0)'
      );
      expect(getComputedStyle(finished).borderTopStyle).toBe('solid');
    });

    it('describes a status, a type and a flexible duration on hover and on keyboard focus', async () => {
      await initializeListing();

      await userEvent.hover(
        within(row('Disk replacement')).getByText(labelInProgress)
      );
      expect(await screen.findByRole('tooltip')).toHaveTextContent(
        labelInProgressDescription
      );
      await userEvent.unhover(
        within(row('Disk replacement')).getByText(labelInProgress)
      );
      await waitFor(() => {
        expect(screen.queryByRole('tooltip')).not.toBeInTheDocument();
      });

      const type = within(row('HTTP')).getByText(labelFlexible);
      act(() => type.focus());
      expect(await screen.findByRole('tooltip')).toHaveTextContent(
        labelFlexibleDescription
      );
      // The value stays its name: the description only adds to it.
      expect(type).toHaveAccessibleDescription(labelFlexibleDescription);
      act(() => type.blur());
      await waitFor(() => {
        expect(screen.queryByRole('tooltip')).not.toBeInTheDocument();
      });

      act(() => within(row('HTTP')).getByText('30m').focus());
      expect(await screen.findByRole('tooltip')).toHaveTextContent(
        'Lasts 30m from when the resource goes down, within the window'
      );
    });

    it('shows how long each downtime lasts, and marks those of a recurrent downtime', async () => {
      await initializeListing();

      expect(within(row('Disk replacement')).getByText('2h')).toBeVisible();
      expect(within(row('HTTP')).getByText('30m')).toBeVisible();
      expect(
        within(row('HTTP')).getByRole('img', {
          name: labelFromRecurrentSchedule
        })
      ).toBeVisible();
      expect(
        within(row('Disk replacement')).queryByRole('img', {
          name: labelFromRecurrentSchedule
        })
      ).not.toBeInTheDocument();
    });

    it('shows a dash for what a downtime does not have', async () => {
      await initializeListing();

      // The dash of a row sits in the column under the header given.
      const isUnder = (dash: HTMLElement, label: string): boolean => {
        const column = header(label).getBoundingClientRect();
        const { left, right } = dash.getBoundingClientRect();

        return left >= column.left && right <= column.right;
      };

      // A host downtime has no service; this downtime has no author.
      expect(
        isUnder(within(row('Disk replacement')).getByText('-'), labelService)
      ).toBe(true);
      expect(isUnder(within(row('Upgrade')).getByText('-'), labelAuthor)).toBe(
        true
      );
    });

    it('shows the start and end dates, how far and exactly when on hover', async () => {
      await initializeListing({ timezone: 'UTC' });

      const [start, end] = Array.from(
        row('HTTP').querySelectorAll('time')
      ) as Array<HTMLElement>;
      expect(start).toHaveAttribute('datetime', fixtureDates.scheduledStart);
      expect(start).toHaveTextContent(
        inZone(fixtureDates.scheduledStart, 'UTC')
      );
      expect(end).toHaveTextContent(inZone(fixtureDates.scheduledEnd, 'UTC'));

      await userEvent.hover(start);

      const tooltip = await screen.findByRole('tooltip');
      expect(tooltip).toHaveTextContent(
        dayjs(fixtureDates.scheduledStart).tz('UTC').format('dddd MMMM D, YYYY')
      );
      expect(tooltip).toHaveTextContent('UTC');
      // Still to come: how far from now.
      expect(tooltip).toHaveTextContent('in 2 days');
    });

    it('tells the dates in the time zone of the user', async () => {
      await initializeListing({ timezone: 'Pacific/Kiritimati' });

      const start = row('HTTP').querySelector('time') as HTMLElement;

      // 14 hours ahead of UTC, often on the next day.
      expect(start).toHaveTextContent(
        inZone(fixtureDates.scheduledStart, 'Pacific/Kiritimati')
      );
      await userEvent.hover(start);
      const tooltip = await screen.findByRole('tooltip');
      expect(tooltip).toHaveTextContent('Pacific/Kiritimati');
    });

    it('shows a dash for a time left unset, and a time it cannot read as received', async () => {
      initialize({ listResponse: odditiesResponse });
      await screen.findByText('Odd times');

      const [start, end] = [labelStart, labelEnd].map((label) =>
        Array.from(
          row('Odd times').querySelectorAll<HTMLElement>('.MuiTableCell-root')
        ).find((cell) => {
          const column = header(label).getBoundingClientRect();
          const { left, right } = cell.getBoundingClientRect();

          return left >= column.left - 1 && right <= column.right + 1;
        })
      );
      expect(start).toHaveTextContent('not a date');
      expect(end).toHaveTextContent('-');
    });

    it('offers the entry time among the columns, as how long ago', async () => {
      await initializeListing({
        selectedColumns: ['host', 'comment', 'entry_time']
      });

      expect(header(labelEntryTime)).toBeVisible();
      expect(row('Disk replacement').querySelector('time')).toHaveTextContent(
        /ago|yesterday|last/
      );
    });

    it('centres the short values under their header', async () => {
      await initializeListing();

      const inProgress = row('Disk replacement');
      const [start, end] = Array.from(inProgress.querySelectorAll('time'));
      // Off by less than 2 px: a pixel of rounding is not a misalignment.
      const offCentre = (element: Element, label: string): number =>
        Math.abs(centre(element) - centre(header(label)));

      expect(
        offCentre(within(inProgress).getByText(labelInProgress), labelStatus)
      ).toBeLessThan(2);
      expect(offCentre(start, labelStart)).toBeLessThan(2);
      expect(offCentre(end, labelEnd)).toBeLessThan(2);
      expect(
        offCentre(within(inProgress).getByText('2h'), labelDuration)
      ).toBeLessThan(2);
      expect(
        offCentre(within(inProgress).getByText(labelFixed), labelType)
      ).toBeLessThan(2);
      expect(
        offCentre(
          within(row('HTTP')).getByRole('img', {
            name: labelFromRecurrentSchedule
          }),
          labelRecurrent
        )
      ).toBeLessThan(2);
      expect(
        offCentre(within(inProgress).getByTitle('admin'), labelAuthor)
      ).toBeLessThan(2);
      expect(
        offCentre(
          within(inProgress).getByRole('button', { name: labelCancelDowntime }),
          labelActions
        )
      ).toBeLessThan(2);
    });

    it('gives the table room to draw its rows', async () => {
      await initializeListing();

      // The listing sizes its table on its container, once measured: a
      // container without height leaves the rows in the page but off screen.
      const text = screen.getByText('Disk replacement');
      await waitFor(() => {
        const { height, left, top, width } = text.getBoundingClientRect();
        expect(
          text.contains(
            document.elementFromPoint(left + width / 2, top + height / 2)
          )
        ).toBe(true);
      });
    });

    it('renders a comment as plain text, its web addresses as links', async () => {
      const { container } = initialize();
      await waitForRequest('@getDowntimes');

      const link = await screen.findByRole('link', {
        name: 'https://example.com/runbook'
      });

      expect(link).toHaveAttribute('href', 'https://example.com/runbook');
      expect(link).toHaveAttribute('rel', 'noopener noreferrer');
      expect(container.querySelector('img[src="x"]')).toBeNull();
      expect(link.parentElement).toHaveAttribute('title', xssComment);
    });

    it('refreshes the listing on demand', async () => {
      await initializeListing();

      const requestCount = getRequestCalls('@getDowntimes').length;

      await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

      await waitForRequest('@getDowntimes');
      expect(getRequestCalls('@getDowntimes')).toHaveLength(requestCount + 1);
    });

    it('keeps the downtimes on screen when a refresh fails, and says so', async () => {
      await initializeListing();

      interceptAPIRequest({
        alias: 'getDowntimes',
        method: Method.GET,
        path: `**${downtimesEndpoint}?**`,
        response: { code: 500, message: 'Internal error' },
        statusCode: 500
      });
      await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

      expect(await screen.findByText(labelLoadingFailed)).toBeInTheDocument();
      expect(screen.getByText('Disk replacement')).toBeInTheDocument();
      expect(screen.queryByText(labelNoDowntime)).not.toBeInTheDocument();
    });

    it('offers to try again when the downtimes could not be loaded at all', async () => {
      initialize({ listFails: true });
      await waitForRequest('@getDowntimes');

      expect(await screen.findByText(labelLoadFailed)).toBeInTheDocument();
      // Nothing on screen may be out of date: there is nothing on screen.
      expect(screen.queryByText(labelLoadingFailed)).not.toBeInTheDocument();
      expect(screen.queryByText(labelNoDowntime)).not.toBeInTheDocument();

      interceptAPIRequest({
        alias: 'getDowntimes',
        method: Method.GET,
        path: `**${downtimesEndpoint}?**`,
        response: downtimesResponse
      });
      await userEvent.click(screen.getByRole('button', { name: labelRetry }));

      await waitForRequest('@getDowntimes');
      expect(await screen.findByText('Disk replacement')).toBeInTheDocument();
      expect(screen.queryByText(labelLoadFailed)).not.toBeInTheDocument();
    });

    it('invites to schedule a first downtime when none is active', async () => {
      initialize({ isEmpty: true });
      await waitForRequest('@getDowntimes');

      expect(await screen.findByText(labelNoDowntime)).toBeInTheDocument();
      // The design system's empty state names its button "create".
      expect(
        screen.getByText(labelScheduleDowntime).closest('button')
      ).toBeEnabled();
    });

    it('leads from the empty state to the past downtimes', async () => {
      initialize({ isEmpty: true });
      await waitForRequest('@getDowntimes');

      await userEvent.click(
        await screen.findByRole('button', { name: labelShowPastDowntimes })
      );

      const { request } = await waitForRequest('@getDowntimes');
      expect(request.url.searchParams.get('status')).toBe(
        'scheduled,in_progress,finished,cancelled'
      );
      // The filters changed: the listing stays, to change them again.
      expect(
        await screen.findByRole('button', { name: labelFilters })
      ).toBeInTheDocument();
      expect(screen.queryByText(labelNoDowntime)).not.toBeInTheDocument();
    });

    it('keeps the listing for filters that match nothing', async () => {
      initialize({ isEmpty: true, storedFilters: { search: 'zzz' } });
      await waitForRequest('@getDowntimes');

      expect(await screen.findByPlaceholderText(labelSearch)).toHaveValue(
        'zzz'
      );
      expect(screen.queryByText(labelNoDowntime)).not.toBeInTheDocument();
    });

    it('searches through the search parameter, from the first page', async () => {
      await initializeListing();

      await userEvent.type(screen.getByPlaceholderText(labelSearch), 'disk');

      const { request } = await waitForRequest('@getDowntimes');
      expect(request.url.searchParams.get('search')).toBe('disk');
      expect(request.url.searchParams.get('page')).toBe('1');
    });

    it('sorts on the column clicked', async () => {
      await initializeListing();

      await userEvent.click(
        within(screen.getByRole('table')).getByLabelText(`Column ${labelEnd}`)
      );

      const { request } = await waitForRequest('@getDowntimes');
      expect(request.url.searchParams.get('sort[end_time]')).toBe('desc');
    });

    it('narrows the listing with the advanced filters, from the first page', async () => {
      await initializeListing();

      await userEvent.click(screen.getByRole('button', { name: labelFilters }));
      const filters = await screen.findByRole('region', { name: labelFilters });

      await userEvent.type(within(filters).getByLabelText(labelHost), 'web');
      const byHost = await waitForRequest('@getDowntimes');
      expect(byHost.request.url.searchParams.get('host_name[lk]')).toBe('web');
      expect(byHost.request.url.searchParams.get('page')).toBe('1');

      await userEvent.click(within(filters).getByLabelText(labelFinished));
      const byStatus = await waitForRequest('@getDowntimes');
      expect(byStatus.request.url.searchParams.get('status')).toBe(
        'scheduled,in_progress,finished'
      );

      await userEvent.click(within(filters).getByLabelText(labelServices));
      const byType = await waitForRequest('@getDowntimes');
      expect(byType.request.url.searchParams.get('type')).toBe('service');

      await userEvent.click(within(filters).getByLabelText(labelOneOffOnly));
      const oneOff = await waitForRequest('@getDowntimes');
      expect(oneOff.request.url.searchParams.get('recurrent')).toBe('false');
      // The panel stays open while the filters change.
      expect(
        screen.getByRole('region', { name: labelFilters })
      ).toBeInTheDocument();
    });

    it('keeps every status when none is picked', async () => {
      await initializeListing({ storedFilters: { statuses: [] } });

      const { request } = getRequestCalls('@getDowntimes')[0];
      expect(request.url.searchParams.get('status')).toBe(
        'scheduled,in_progress,finished,cancelled'
      );
    });

    it('clears the filters of the panel, keeping the search', async () => {
      initialize({
        storedFilters: {
          hostName: 'web',
          recurrence: 'recurrent',
          search: 'disk',
          statuses: ['finished']
        }
      });
      await waitForRequest('@getDowntimes');

      await userEvent.click(
        await screen.findByRole('button', { name: labelFilters })
      );
      const filters = await screen.findByRole('region', { name: labelFilters });
      await userEvent.click(
        within(filters).getByRole('button', { name: labelClearFilters })
      );

      const { request } = await waitForRequest('@getDowntimes');
      expect(request.url.searchParams.has('host_name[lk]')).toBe(false);
      expect(request.url.searchParams.has('recurrent')).toBe(false);
      expect(request.url.searchParams.get('status')).toBe(
        'scheduled,in_progress'
      );
      expect(request.url.searchParams.get('search')).toBe('disk');
      expect(within(filters).getByLabelText(labelHost)).toHaveValue('');
      expect(
        within(filters).getByRole('button', { name: labelClearFilters })
      ).toBeDisabled();
    });

    it('applies a search a link gives, over the default filters, once', async () => {
      initialize({
        search: '?search=web-01',
        storedFilters: { author: 'jdoe' }
      });

      await waitFor(() => {
        expect(
          getRequestCalls('@getDowntimes').some(
            ({ request }) => request.url.searchParams.get('search') === 'web-01'
          )
        ).toBe(true);
      });
      const { request } = getRequestCalls('@getDowntimes').findLast(
        ({ request: { url } }) => url.searchParams.get('search') === 'web-01'
      ) as ReturnType<typeof getRequestCalls>[number];
      expect(request.url.searchParams.has('author[lk]')).toBe(false);
      // The stored filters it replaces were never asked for.
      expect(
        getRequestCalls('@getDowntimes').every(
          ({ request: { url } }) => url.searchParams.get('search') === 'web-01'
        )
      ).toBe(true);
      expect(await screen.findByPlaceholderText(labelSearch)).toHaveValue(
        'web-01'
      );
      expect(window.location.search).toBe('');
    });

    it('applies the host and service names a link gives to their filters, once', async () => {
      initialize({
        search: '?host_name=web-01&service_name=HTTP',
        storedFilters: { search: 'old' }
      });

      await waitFor(() => {
        expect(
          getRequestCalls('@getDowntimes').some(
            ({ request }) =>
              request.url.searchParams.get('host_name[lk]') === 'web-01' &&
              request.url.searchParams.get('service_name[lk]') === 'HTTP'
          )
        ).toBe(true);
      });
      const { request } = getRequestCalls('@getDowntimes').findLast(
        ({ request: { url } }) => url.searchParams.has('host_name[lk]')
      ) as ReturnType<typeof getRequestCalls>[number];
      expect(request.url.searchParams.has('search')).toBe(false);
      // The stored filters it replaces were never asked for.
      expect(
        getRequestCalls('@getDowntimes').every(
          ({ request: { url } }) => !url.searchParams.has('search')
        )
      ).toBe(true);
      expect(window.location.search).toBe('');
    });

    it('waits for a retry under way before offering another', async () => {
      initialize({ listFails: true });
      await waitForRequest('@getDowntimes');
      await screen.findByText(labelLoadFailed);

      interceptAPIRequest({
        alias: 'getDowntimes',
        delay: 400,
        method: Method.GET,
        path: `**${downtimesEndpoint}?**`,
        response: downtimesResponse
      });
      await userEvent.click(screen.getByRole('button', { name: labelRetry }));

      expect(screen.getByRole('button', { name: labelRetry })).toBeDisabled();
      expect(await screen.findByText('Disk replacement')).toBeInTheDocument();
    });

    it('drops the rows of other filters when the request for the new ones fails', async () => {
      await initializeListing();

      interceptAPIRequest({
        alias: 'getDowntimes',
        method: Method.GET,
        path: `**${downtimesEndpoint}?**`,
        response: { code: 500, message: 'Internal error' },
        statusCode: 500
      });
      await userEvent.type(screen.getByPlaceholderText(labelSearch), 'db');
      await waitForRequest('@getDowntimes');

      // Those rows answer another search: shown, they would pass for its
      // result, and could be cancelled.
      expect(await screen.findByText(labelLoadFailed)).toBeInTheDocument();
      expect(screen.queryByText('Disk replacement')).not.toBeInTheDocument();
      expect(
        screen.queryByRole('button', { name: labelCancelDowntime })
      ).not.toBeInTheDocument();
      expect(screen.queryByText(labelLoadingFailed)).not.toBeInTheDocument();
    });
  });
};
