import {
  interceptAPIRequest,
  interceptRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { delay, HttpResponse, type JsonBodyType } from 'msw';

import { labelPreviewRemainsEmpty } from '../../../translatedLabels';
import { hostGroupHealthEndpoint } from '../api/endpoints';
import {
  labelClusterStatusError,
  labelClusterStatusForbidden,
  labelClusterStatusPublisherForbidden,
  labelClusterStatusUnreachable,
  labelDashboardChanged,
  labelNoHostGroupAvailable,
  labelNoHostToDisplay
} from '../translatedLabels';
import initialize from './initialize';
import {
  emptyGroup,
  healthResponse,
  linuxGroup,
  selectedHostGroups
} from './utils';

const failure = { code: 500, message: 'Boom' };

// Answers the requests in turn, the last answer for any later request.
const respondInTurn = (
  answers: Array<{ body: unknown; delay?: number; status?: number }>,
  path = `**${hostGroupHealthEndpoint}`
): void => {
  let call = 0;

  interceptRequest(
    Method.GET,
    path,
    async () => {
      const answer = answers[Math.min(call, answers.length - 1)];
      call += 1;

      if (answer.delay) {
        await delay(answer.delay);
      }

      return HttpResponse.json(answer.body as JsonBodyType, {
        status: answer.status ?? 200
      });
    },
    'getHostGroupHealth'
  );
};

const findCluster = async (name: string): Promise<HTMLElement> =>
  screen.findByRole('region', { name });

const getSquares = (cluster: HTMLElement): Array<HTMLElement> =>
  within(cluster)
    .getAllByRole('link')
    .filter((link) => !link.getAttribute('aria-label')?.startsWith('Show'));

const squareNames = (cluster: HTMLElement): Array<string> =>
  getSquares(cluster).map(
    (square) => square.getAttribute('aria-label')?.split(':')[0] ?? ''
  );

const getSquare = (cluster: HTMLElement, name: string): HTMLElement =>
  within(cluster).getByRole('link', { name: new RegExp(`^${name}:`) });

describe('Cluster status widget', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  describe('data', () => {
    it('reads the selected host groups from API Platform', async () => {
      initialize();

      const { request } = await waitForRequest('@getHostGroupHealth');

      expect(request.url.pathname).toContain(
        '/api/monitoring/host_groups/health'
      );
      expect(request.url.pathname).not.toContain('/api/latest');
      expect(request.url.searchParams.getAll('host_group_id[]')).toEqual([
        '3',
        '5'
      ]);
      expect(request.url.searchParams.get('ignore_handled_problems')).toBe(
        'true'
      );
      expect(await findCluster('Linux')).toBeVisible();
    });

    it('shows a skeleton while loading', async () => {
      initialize({ delay: 500 });

      expect(await screen.findByTestId('cluster-status-loading')).toBeVisible();
      expect(await findCluster('Linux')).toBeVisible();
    });

    it('shows an error when the cluster status cannot be loaded', async () => {
      initialize({ response: { code: 500, message: 'Boom' }, statusCode: 500 });

      expect(await screen.findByText(labelClusterStatusError)).toBeVisible();
    });

    it('shows the error, never a blank widget, when the answer is not the one expected', async () => {
      initialize({
        response: healthResponse([
          {
            ...linuxGroup,
            // as from a server that predates the stopped pollers
            hosts: linuxGroup.hosts.map(
              ({ is_poller_running: _isPollerRunning, ...host }) => host
            )
          }
        ])
      });

      expect(await screen.findByText(labelClusterStatusError)).toBeVisible();
      expect(
        screen.queryByRole('region', { name: 'Linux' })
      ).not.toBeInTheDocument();
    });

    it('says when the user is not allowed to see the cluster status', async () => {
      initialize({
        response: { code: 403, message: 'Forbidden' },
        statusCode: 403
      });

      expect(
        await screen.findByText('You are not allowed to see the cluster status')
      ).toBeVisible();
      expect(
        screen.queryByText(labelClusterStatusError)
      ).not.toBeInTheDocument();
    });

    it('says when Centreon cannot be reached', async () => {
      interceptRequest(
        Method.GET,
        `**${hostGroupHealthEndpoint}`,
        () => HttpResponse.error(),
        'getHostGroupHealth'
      );
      initialize({ isMocked: false });

      expect(
        await screen.findByText(labelClusterStatusUnreachable)
      ).toBeVisible();
    });

    it('says the same when Centreon answers something that cannot be read', async () => {
      interceptRequest(
        Method.GET,
        `**${hostGroupHealthEndpoint}`,
        () =>
          new HttpResponse('<html>Proxy error</html>', {
            headers: { 'Content-Type': 'application/json' },
            status: 502
          }),
        'getHostGroupHealth'
      );
      initialize({ isMocked: false });

      expect(
        await screen.findByText(labelClusterStatusUnreachable)
      ).toBeVisible();
    });
  });

  describe('failed loads', () => {
    afterEach(() => {
      rs.useRealTimers();
    });

    it('keeps the clusters when a refresh fails, marked stale with the time of the last load', async () => {
      respondInTurn([
        { body: healthResponse() },
        { body: failure, status: 500 }
      ]);
      const { update } = initialize({ isMocked: false });

      await findCluster('Linux');
      update({ refreshCount: 1 });

      const alert = await screen.findByRole('alert');
      // with the cause, here the generic one
      expect(alert).toHaveTextContent(
        /^The cluster status could not be refreshed\. Last loaded at \d{1,2}:\d{2}( [AP]M)?\. The cluster status cannot be loaded\.$/
      );
      const linux = await findCluster('Linux');
      expect(linux).toBeVisible();
      expect(linux.closest('[data-stale="true"]')).toHaveClass('opacity-60');
      expect(
        screen.queryByText(labelClusterStatusError)
      ).not.toBeInTheDocument();
    });

    it('shows the date of a last load on another day as it is, unescaped', async () => {
      // The clock and the widget's minute tick only: the requests and
      // waitFor keep their real timers
      rs.useFakeTimers({ toFake: ['Date', 'setInterval', 'clearInterval'] });
      rs.setSystemTime(new Date('2026-12-19T10:00:00Z'));
      respondInTurn([
        { body: healthResponse() },
        { body: failure, status: 500 }
      ]);
      const { update } = initialize({ isMocked: false });

      await findCluster('Linux');
      rs.setSystemTime(new Date('2026-12-20T10:00:00Z'));
      act(() => {
        rs.advanceTimersByTime(60_000);
      });
      update({ refreshCount: 1 });

      const alert = await screen.findByRole('alert');
      expect(alert).toHaveTextContent('Last loaded at 12/19/2026');
      expect(alert.textContent).not.toContain('&#x2F;');
    });

    it('marks the clusters stale when a refresh has not answered for two intervals', async () => {
      respondInTurn([
        { body: healthResponse() },
        // the refresh hangs: it neither answers nor fails
        { body: healthResponse(), delay: 60_000 }
      ]);
      initialize({
        isMocked: false,
        panelOptions: { refreshInterval: 'custom', refreshIntervalCustom: 1 }
      });

      const linux = await findCluster('Linux');
      expect(screen.queryByRole('alert')).not.toBeInTheDocument();

      const alert = await screen.findByRole('alert', {}, { timeout: 5000 });
      expect(alert).toHaveTextContent(
        /^The cluster status could not be refreshed\. Last loaded at \d{1,2}:\d{2}( [AP]M)?\.$/
      );
      expect(linux.closest('[data-stale="true"]')).toHaveClass('opacity-60');
    });

    it('tells in the stale banner why a refresh failed', async () => {
      respondInTurn([
        { body: healthResponse() },
        { body: { code: 403, message: 'Forbidden' }, status: 403 }
      ]);
      const { update } = initialize({ isMocked: false });

      await findCluster('Linux');
      update({ refreshCount: 1 });

      const alert = await screen.findByRole('alert');
      expect(alert).toHaveTextContent(
        /^The cluster status could not be refreshed\. Last loaded at .+\. You are not allowed to see the cluster status$/
      );
      expect(await findCluster('Linux')).toBeVisible();
    });

    it('tells a failed load apart from host groups not available when the selection changes', async () => {
      respondInTurn([
        { body: healthResponse() },
        { body: failure, status: 500 }
      ]);
      const { update } = initialize({ isMocked: false });

      await findCluster('Linux');
      update({ resources: selectedHostGroups([{ id: 7, name: 'Windows' }]) });

      expect(await screen.findByText(labelClusterStatusError)).toBeVisible();
      expect(
        screen.queryByRole('region', { name: 'Linux' })
      ).not.toBeInTheDocument();
      expect(
        screen.queryByText(labelNoHostGroupAvailable)
      ).not.toBeInTheDocument();
      expect(
        screen.queryByText(/not available to you/)
      ).not.toBeInTheDocument();
    });

    it('shows the skeleton rather than the clusters of other options until they are read', async () => {
      respondInTurn([
        { body: healthResponse() },
        { body: healthResponse(), delay: 500 }
      ]);
      const { update } = initialize({ isMocked: false });

      await findCluster('Linux');
      update({ panelOptions: { ignoreHandledProblems: false } });

      expect(await screen.findByTestId('cluster-status-loading')).toBeVisible();
      expect(
        screen.queryByRole('region', { name: 'Linux' })
      ).not.toBeInTheDocument();
      await waitFor(() => {
        expect(
          screen.queryByTestId('cluster-status-loading')
        ).not.toBeInTheDocument();
      });
      expect(await findCluster('Linux')).toBeVisible();
    });
  });

  describe('update time', () => {
    afterEach(() => {
      rs.useRealTimers();
    });

    it('always tells when the clusters were loaded', async () => {
      initialize();

      await findCluster('Linux');

      expect(screen.getByTestId('cluster-status-updated-at')).toHaveTextContent(
        /^Updated at \d{1,2}:\d{2}( [AP]M)?$/
      );
      expect(screen.queryByRole('alert')).not.toBeInTheDocument();
    });

    it('tells the date as well, unescaped, when they were loaded on another day', async () => {
      // The clock and the widget's minute tick only: the requests and
      // waitFor keep their real timers
      rs.useFakeTimers({ toFake: ['Date', 'setInterval', 'clearInterval'] });
      rs.setSystemTime(new Date('2026-12-19T10:00:00Z'));
      initialize();

      await findCluster('Linux');
      expect(screen.getByTestId('cluster-status-updated-at')).toHaveTextContent(
        'Updated at 10:00 AM'
      );

      // the next day, without any other load or render than the minute tick
      rs.setSystemTime(new Date('2026-12-20T10:00:00Z'));
      act(() => {
        rs.advanceTimersByTime(60_000);
      });

      expect(screen.getByTestId('cluster-status-updated-at')).toHaveTextContent(
        'Updated at 12/19/2026 10:00 AM'
      );
    });
  });

  describe('clusters', () => {
    it('shows each host group in its own outlined block, with its state and summary', async () => {
      initialize();

      const linux = await findCluster('Linux');
      const empty = await findCluster('Empty');

      expect(linux).toHaveClass('border-solid');
      expect(within(linux).getByText('Linux')).toBeVisible();
      // 2 hosts in problem (web-01 down, db-01 critical) out of 6: 33 %
      expect(within(linux).getByText('Degraded')).toBeVisible();
      expect(within(linux).getByText('Hosts: 6')).toBeVisible();
      // the counts of the API cover the hosts the limit left out
      expect(within(linux).getByText('OK: 4')).toBeVisible();
      expect(within(linux).getByText('Critical: 2')).toBeVisible();
      expect(within(linux).getByText('Not shown: 2')).toBeVisible();

      expect(within(empty).getByText('No host')).toBeVisible();
      expect(within(empty).getByText(labelNoHostToDisplay)).toBeVisible();
    });

    it('applies the cluster thresholds of the options', async () => {
      initialize({ panelOptions: { criticalThreshold: 30 } });

      expect(
        within(await findCluster('Linux')).getByText('Critical')
      ).toBeVisible();
    });

    it('tells when the degraded threshold is above the critical one', async () => {
      initialize({
        panelOptions: { criticalThreshold: 10, degradedThreshold: 60 }
      });

      await findCluster('Linux');

      expect(
        screen.getByText(
          'The degraded threshold is above the critical threshold: the lower one is used as the degraded threshold.'
        )
      ).toBeVisible();
    });

    it('says nothing of thresholds set in order', async () => {
      initialize({
        panelOptions: { criticalThreshold: 60, degradedThreshold: 10 }
      });

      await findCluster('Linux');

      expect(
        screen.queryByText(/degraded threshold is above/)
      ).not.toBeInTheDocument();
    });

    it('links the hosts the limit left out to Resources Status', async () => {
      initialize();

      const link = within(await findCluster('Linux')).getByRole('link', {
        name: 'Show the 2 other hosts of Linux in Resources Status'
      });

      expect(link).toHaveTextContent('+2');
      expect(link).toHaveAttribute('target', '_blank');
      expect(decodeURIComponent(link.getAttribute('href') ?? '')).toContain(
        '"name":"host_group","value":[{"id":"Linux","name":"Linux"}]'
      );
    });

    it('tells how many selected host groups are not available, without naming them', async () => {
      initialize({
        resources: selectedHostGroups([
          { id: 3, name: 'Linux' },
          { id: 9, name: 'Hidden group' }
        ]),
        response: healthResponse([linuxGroup])
      });

      expect(
        await screen.findByText(
          'Host groups no longer existing or not available to you: 1'
        )
      ).toBeVisible();
      expect(screen.queryByText(/Hidden group/)).not.toBeInTheDocument();
    });

    it('displays the first 20 selected host groups only, and says so', async () => {
      const groups = Array.from({ length: 21 }, (_, index) => ({
        id: index + 1,
        name: `Group ${index + 1}`
      }));
      initialize({ resources: selectedHostGroups(groups) });

      const { request } = await waitForRequest('@getHostGroupHealth');

      expect(request.url.searchParams.getAll('host_group_id[]')).toEqual(
        groups.slice(0, 20).map(({ id }) => String(id))
      );
      expect(
        await screen.findByText(
          'Only the first 20 selected host groups are displayed.'
        )
      ).toBeVisible();
    });

    it('ignores a host group no longer selected', async () => {
      initialize({
        resources: selectedHostGroups([{ id: 3, name: 'Linux' }]),
        response: healthResponse([emptyGroup, linuxGroup])
      });

      expect(await findCluster('Linux')).toBeVisible();
      expect(
        screen.queryByRole('region', { name: 'Empty' })
      ).not.toBeInTheDocument();
      expect(
        screen.queryByText(/not available to you/)
      ).not.toBeInTheDocument();
    });

    describe('pending hosts', () => {
      const pendingHost = {
        ...linuxGroup.hosts[3],
        color: 'pending',
        id: 21,
        name: 'new-01',
        services: {
          critical: { handled: 0, unhandled: 0 },
          ok: 0,
          pending: 2,
          total: 2,
          unknown: { handled: 0, unhandled: 0 },
          warning: { handled: 0, unhandled: 0 }
        },
        status: 'pending'
      };
      const pendingHosts = ['new-01', 'new-02', 'new-03', 'new-04'].map(
        (name, index) => ({ ...pendingHost, id: 21 + index, name })
      );
      const counts = { critical: 0, ok: 0, pending: 0, unknown: 0, warning: 0 };

      it('says a group whose hosts are all pending is not checked yet, never healthy', async () => {
        initialize({
          resources: selectedHostGroups([{ id: 3, name: 'Linux' }]),
          response: healthResponse([
            {
              ...linuxGroup,
              host_counts: { ...counts, pending: 4 },
              hosts: pendingHosts,
              total_hosts: 4
            }
          ])
        });

        const linux = await findCluster('Linux');

        expect(within(linux).getByText('Not checked yet')).toBeVisible();
        expect(within(linux).queryByText('Healthy')).not.toBeInTheDocument();
      });

      it('rates a mostly pending group on its checked hosts only, never healthy for its pending ones', async () => {
        initialize({
          resources: selectedHostGroups([{ id: 3, name: 'Linux' }]),
          response: healthResponse([
            {
              ...linuxGroup,
              // 1 host down out of 5: 20 %, healthy if the pending ones counted
              host_counts: { ...counts, critical: 1, pending: 4 },
              hosts: [linuxGroup.hosts[0], ...pendingHosts],
              total_hosts: 5
            }
          ])
        });

        const linux = await findCluster('Linux');

        expect(within(linux).getByText('Critical')).toBeVisible();
        expect(within(linux).queryByText('Healthy')).not.toBeInTheDocument();
        expect(
          within(linux).queryByText('Not checked yet')
        ).not.toBeInTheDocument();
      });
    });

    it('tells when none of the selected host groups is available', async () => {
      initialize({ response: healthResponse([]) });

      expect(await screen.findByText(labelNoHostGroupAvailable)).toBeVisible();
    });
  });

  describe('squares', () => {
    it('colours each host from its state and its services, the most severe first', async () => {
      initialize();

      const linux = await findCluster('Linux');

      expect(squareNames(linux)).toEqual([
        'web-01',
        'db-01',
        'app-01',
        'web-02'
      ]);
      expect(getSquare(linux, 'web-01')).toHaveAccessibleName(
        'web-01: Critical'
      );
      expect(getSquare(linux, 'web-01').parentElement).toHaveAttribute(
        'data-intensity',
        '4'
      );
      expect(getSquare(linux, 'db-01')).toHaveAccessibleName(
        'db-01: Critical. Services in problem: 1 of 40'
      );
      expect(getSquare(linux, 'db-01').parentElement).toHaveAttribute(
        'data-intensity',
        '1'
      );
      // its only problem is acknowledged: it does not count, the square is marked
      expect(getSquare(linux, 'app-01')).toHaveAccessibleName(
        'app-01: OK. Known problem: acknowledged or in downtime'
      );
      expect(
        getSquare(linux, 'app-01').querySelector('[data-handled-marker]')
      ).toBeInTheDocument();
      expect(getSquare(linux, 'web-02')).toHaveAccessibleName('web-02: OK');
    });

    it('shows a host down and handled in the colour of its state, the cluster still healthy', async () => {
      const handledDown = (
        id: number,
        name: string,
        handled: { is_acknowledged: boolean; is_in_downtime: boolean }
      ): (typeof linuxGroup.hosts)[number] => ({
        ...linuxGroup.hosts[3],
        ...handled,
        id,
        is_host_down: false,
        name,
        status: 'down'
      });
      initialize({
        resources: selectedHostGroups([{ id: 3, name: 'Linux' }]),
        response: healthResponse([
          {
            ...linuxGroup,
            host_counts: {
              critical: 0,
              ok: 3,
              pending: 0,
              unknown: 0,
              warning: 0
            },
            hosts: [
              handledDown(21, 'acked-01', {
                is_acknowledged: true,
                is_in_downtime: false
              }),
              handledDown(22, 'maint-01', {
                is_acknowledged: false,
                is_in_downtime: true
              }),
              linuxGroup.hosts[3]
            ],
            total_hosts: 3
          }
        ])
      });

      const linux = await findCluster('Linux');

      expect(getSquare(linux, 'acked-01')).toHaveAccessibleName(
        'acked-01: Down (Acknowledged)'
      );
      expect(getSquare(linux, 'acked-01')).toHaveClass(
        'bg-action-acknowledged-background'
      );
      expect(getSquare(linux, 'acked-01').parentElement).toHaveAttribute(
        'data-handled',
        'acknowledged'
      );
      expect(
        getSquare(linux, 'acked-01').querySelector('[data-handled-marker]')
      ).not.toBeInTheDocument();
      expect(getSquare(linux, 'maint-01')).toHaveAccessibleName(
        'maint-01: Down (In downtime)'
      );
      expect(getSquare(linux, 'maint-01')).toHaveClass(
        'bg-action-in-downtime-background'
      );
      expect(
        getComputedStyle(getSquare(linux, 'acked-01')).backgroundColor
      ).not.toBe(getComputedStyle(getSquare(linux, 'web-02')).backgroundColor);
      expect(within(linux).getByText('Healthy')).toBeVisible();
    });

    it('keeps the critical hue of a host down and handled when handled problems count', async () => {
      initialize({
        panelOptions: { ignoreHandledProblems: false },
        resources: selectedHostGroups([{ id: 3, name: 'Linux' }]),
        response: healthResponse([
          {
            ...linuxGroup,
            hosts: [
              {
                ...linuxGroup.hosts[0],
                is_acknowledged: true,
                name: 'acked-01'
              }
            ],
            total_hosts: 1
          }
        ])
      });

      const linux = await findCluster('Linux');

      expect(getSquare(linux, 'acked-01')).toHaveClass(
        'bg-status-background-error'
      );
      expect(getSquare(linux, 'acked-01').parentElement).not.toHaveAttribute(
        'data-handled'
      );
    });

    it('paints the hue of the worst problem, lighter when fewer services are affected', async () => {
      initialize();

      const linux = await findCluster('Linux');
      const background = (name: string): string =>
        getComputedStyle(getSquare(linux, name)).backgroundColor;

      // web-01 down: the full critical hue; db-01, 1 service of 40: the faintest
      expect(getSquare(linux, 'web-01')).toHaveClass(
        'bg-status-background-error',
        'border-status-background-error'
      );
      expect(getSquare(linux, 'db-01')).toHaveClass(
        'bg-status-background-error/40',
        'border-status-background-error'
      );
      expect(getSquare(linux, 'web-02')).toHaveClass(
        'bg-status-background-success'
      );
      // and the classes do paint
      expect(background('web-01')).not.toBe('rgba(0, 0, 0, 0)');
      expect(background('db-01')).not.toBe(background('web-01'));
      expect(background('web-02')).not.toBe(background('web-01'));
    });

    it('counts the handled problems when the option says so', async () => {
      initialize({
        panelOptions: { ignoreHandledProblems: false },
        response: healthResponse([
          {
            ...linuxGroup,
            host_counts: {
              critical: 3,
              ok: 3,
              pending: 0,
              unknown: 0,
              warning: 0
            },
            // the API counts the acknowledged critical of app-01
            hosts: linuxGroup.hosts.map((host) =>
              host.name === 'app-01'
                ? { ...host, affected_services: 1, color: 'critical' }
                : host
            )
          }
        ])
      });

      const { request } = await waitForRequest('@getHostGroupHealth');
      expect(request.url.searchParams.get('ignore_handled_problems')).toBe(
        'false'
      );

      const linux = await findCluster('Linux');

      expect(getSquare(linux, 'app-01')).toHaveAccessibleName(
        'app-01: Critical. Services in problem: 1 of 4. Known problem: acknowledged or in downtime'
      );
      expect(within(linux).getByText('Critical: 3')).toBeVisible();
    });

    it('sorts the hosts by name when the option says so', async () => {
      initialize({ panelOptions: { sortBy: 'name' } });

      expect(squareNames(await findCluster('Linux'))).toEqual([
        'app-01',
        'db-01',
        'web-01',
        'web-02'
      ]);
    });

    it('opens Resources Status on the host in a new tab', async () => {
      initialize();

      const square = getSquare(await findCluster('Linux'), 'db-01');
      const href = decodeURIComponent(square.getAttribute('href') ?? '');

      expect(square).toHaveAttribute('target', '_blank');
      expect(href).toContain('/monitoring/resources?');
      expect(href).toContain(
        '"name":"parent_name","value":[{"id":"\\\\bdb-01\\\\b"'
      );
      expect(href).toContain('"uuid":"h12"');
    });

    it('details the host in a tooltip on hover', async () => {
      initialize();

      await userEvent.hover(getSquare(await findCluster('Linux'), 'db-01'));

      const tooltip = await screen.findByRole('tooltip');
      expect(within(tooltip).getByText('db-01')).toBeVisible();
      expect(within(tooltip).getByText('Up')).toBeVisible();

      const breakdown = within(tooltip).getByRole('list', { name: 'Services' });
      const statuses = within(breakdown).getAllByRole('listitem');
      expect(statuses).toHaveLength(2);
      expect(statuses[0]).toHaveTextContent('Critical1');
      expect(statuses[1]).toHaveTextContent('OK39');

      const problems = within(tooltip).getByRole('list', {
        name: 'Services in problem'
      });
      expect(within(problems).getByRole('listitem')).toHaveTextContent(
        'Disk /varCritical'
      );
      expect(
        within(tooltip).getByText('Click to open in Resources Status')
      ).toBeVisible();
    });

    it('details the host in a tooltip on keyboard focus', async () => {
      initialize();

      await findCluster('Linux');
      await userEvent.tab();

      const tooltip = await screen.findByRole('tooltip');
      expect(within(tooltip).getByText('web-01')).toBeVisible();
      expect(within(tooltip).getByText('Down')).toBeVisible();
    });

    it('tells the handled problems apart in the tooltip', async () => {
      initialize();

      await userEvent.hover(getSquare(await findCluster('Linux'), 'app-01'));

      const tooltip = await screen.findByRole('tooltip');
      const breakdown = within(tooltip).getByRole('list', { name: 'Services' });
      expect(within(breakdown).getAllByRole('listitem')[0]).toHaveTextContent(
        'Critical11 handled'
      );

      const problems = within(tooltip).getByRole('list', {
        name: 'Services in problem'
      });
      expect(
        within(problems).getByRole('img', { name: 'Acknowledged' })
      ).toBeVisible();
      expect(
        within(tooltip).getByText('Known problem: acknowledged or in downtime')
      ).toBeVisible();
    });

    it('does not link the squares in the preview', async () => {
      initialize({
        isFromPreview: true,
        response: healthResponse([linuxGroup, emptyGroup])
      });

      const linux = await findCluster('Linux');

      expect(within(linux).queryAllByRole('link')).toHaveLength(0);
      expect(
        within(linux).getByRole('img', { name: 'web-01: Critical' })
      ).toBeVisible();
    });
  });

  describe('stopped pollers', () => {
    // db-01's poller stopped, and so did the poller of a host the limit left out
    const staleLinux = {
      ...linuxGroup,
      hosts: linuxGroup.hosts.map((host) =>
        host.name === 'db-01' ? { ...host, is_poller_running: false } : host
      ),
      hosts_on_stopped_poller: 2
    };

    it('shows a host on a stopped poller as stale, its last colour still counted', async () => {
      initialize({ response: healthResponse([emptyGroup, staleLinux]) });

      const linux = await findCluster('Linux');
      const square = getSquare(linux, 'db-01');

      expect(square).toHaveAccessibleName(
        'db-01: Critical. Services in problem: 1 of 40. Its poller is not running: this status may be out of date'
      );
      expect(square.parentElement).toHaveAttribute('data-stale', 'true');
      expect(square.parentElement).toHaveAttribute('data-severity', 'critical');
      expect(square).toHaveClass(
        'border-dashed',
        'bg-action-disabled-background'
      );
      expect(square.querySelector('[data-stale-marker]')).toBeInTheDocument();
      expect(getSquare(linux, 'web-02').parentElement).toHaveAttribute(
        'data-stale',
        'false'
      );
      expect(
        getSquare(linux, 'web-02').querySelector('[data-stale-marker]')
      ).not.toBeInTheDocument();

      // the state still counts its last colour; the group says it may be stale
      expect(within(linux).getByText('Degraded')).toBeVisible();
      expect(within(linux).getByText('Critical: 2')).toBeVisible();
      expect(
        within(linux).getByText('Hosts on a stopped poller: 2')
      ).toBeVisible();
      expect(
        within(await findCluster('Empty')).queryByText(
          /Hosts on a stopped poller/
        )
      ).not.toBeInTheDocument();
    });

    it('says in the tooltip that the status may be out of date', async () => {
      initialize({ response: healthResponse([emptyGroup, staleLinux]) });

      await userEvent.hover(getSquare(await findCluster('Linux'), 'db-01'));

      expect(
        within(await screen.findByRole('tooltip')).getByText(
          'Its poller is not running: this status may be out of date'
        )
      ).toBeVisible();
    });
  });

  describe('refreshes', () => {
    // db-01's critical service turned into a warning; the other hosts are the same
    const refreshedLinux = {
      ...linuxGroup,
      host_counts: { ...linuxGroup.host_counts, critical: 1, warning: 1 },
      hosts: linuxGroup.hosts.map((host) =>
        host.name === 'db-01'
          ? {
              ...host,
              color: 'warning',
              problems: [{ ...host.problems[0], status: 'warning' }],
              services: {
                ...host.services,
                critical: { handled: 0, unhandled: 0 },
                warning: { handled: 0, unhandled: 1 }
              }
            }
          : host
      )
    };

    it('recovers from a failed refresh with the new data', async () => {
      respondInTurn([
        { body: healthResponse() },
        { body: failure, status: 500 },
        { body: healthResponse([emptyGroup, refreshedLinux]) }
      ]);
      const { update } = initialize({ isMocked: false });

      await findCluster('Linux');
      update({ refreshCount: 1 });
      expect(await screen.findByRole('alert')).toBeVisible();

      update({ refreshCount: 2 });

      await waitFor(() => {
        expect(
          getSquare(screen.getByRole('region', { name: 'Linux' }), 'db-01')
            .parentElement
        ).toHaveAttribute('data-severity', 'warning');
      });
      const linux = await findCluster('Linux');
      expect(screen.queryByRole('alert')).not.toBeInTheDocument();
      expect(linux.parentElement).toHaveAttribute('data-stale', 'false');
      expect(linux.parentElement).not.toHaveClass('opacity-60');
    });

    it('hides how many host groups are not available while the data is stale', async () => {
      respondInTurn([
        { body: healthResponse([linuxGroup]) },
        { body: failure, status: 500 }
      ]);
      const { update } = initialize({
        isMocked: false,
        resources: selectedHostGroups([
          { id: 3, name: 'Linux' },
          { id: 9, name: 'Hidden group' }
        ])
      });

      expect(
        await screen.findByText(
          'Host groups no longer existing or not available to you: 1'
        )
      ).toBeVisible();

      update({
        refreshCount: 1,
        resources: selectedHostGroups([
          { id: 3, name: 'Linux' },
          { id: 9, name: 'Hidden group' }
        ])
      });

      expect(await screen.findByRole('alert')).toBeVisible();
      expect(
        screen.queryByText(/not available to you/)
      ).not.toBeInTheDocument();
    });

    it('repaints a square whose host changed on a refetch', async () => {
      respondInTurn([
        { body: healthResponse() },
        { body: healthResponse([emptyGroup, refreshedLinux]) }
      ]);
      initialize({
        isMocked: false,
        panelOptions: { refreshInterval: 'custom', refreshIntervalCustom: 1 }
      });
      const linux = await findCluster('Linux');

      await waitFor(
        () => {
          expect(getSquare(linux, 'db-01').parentElement).toHaveAttribute(
            'data-severity',
            'warning'
          );
        },
        { timeout: 3000 }
      );
      expect(getSquare(linux, 'db-01')).toHaveAccessibleName(
        'db-01: Warning. Services in problem: 1 of 40'
      );
    });
  });

  describe('tooltip details', () => {
    const busyHost = {
      ...linuxGroup.hosts[1],
      is_in_downtime: true,
      name: 'busy-01',
      problems: [
        {
          is_acknowledged: false,
          is_in_downtime: false,
          name: 'Disk /var',
          status: 'critical'
        }
      ],
      services: {
        ...linuxGroup.hosts[1].services,
        critical: { handled: 0, unhandled: 3 },
        total: 42
      }
    };

    it('tells how many more services are in problem than listed, and the host downtime', async () => {
      initialize({
        response: healthResponse([{ ...linuxGroup, hosts: [busyHost] }])
      });

      await userEvent.hover(getSquare(await findCluster('Linux'), 'busy-01'));

      const tooltip = await screen.findByRole('tooltip');
      expect(within(tooltip).getByText('And 2 more')).toBeVisible();
      expect(
        within(within(tooltip).getByRole('banner')).getByRole('img', {
          name: 'In downtime'
        })
      ).toBeVisible();
    });

    it('does not offer to open Resources Status in the preview', async () => {
      initialize({ isFromPreview: true });

      await userEvent.hover(
        within(await findCluster('Linux')).getByRole('img', { name: /^db-01:/ })
      );

      expect(await screen.findByRole('tooltip')).toBeVisible();
      expect(
        screen.queryByText('Click to open in Resources Status')
      ).not.toBeInTheDocument();
    });
  });

  describe('names', () => {
    it('shows special characters in the names as they are, without escaping them twice', async () => {
      const name = 'R&D <eu>';
      initialize({
        resources: selectedHostGroups([{ id: 3, name }]),
        response: healthResponse([
          {
            ...linuxGroup,
            hosts: [{ ...linuxGroup.hosts[0], name: `${name} "web"` }],
            name
          }
        ])
      });

      const cluster = await findCluster(name);

      expect(within(cluster).getByText(name)).toBeVisible();
      expect(
        within(cluster).getByRole('link', { name: `${name} "web": Critical` })
      ).toBeVisible();
      expect(
        within(cluster).getByRole('link', {
          name: `Show the 5 other hosts of ${name} in Resources Status`
        })
      ).toBeVisible();
    });
  });

  describe('public page', () => {
    const publicWidgetPath =
      '**/it-edition-extensions/monitoring/dashboards/playlists/abc123/dashboards/1/widgets/cluster-widget';
    // What the IT Edition module serves: the members only, without JSON-LD.
    const publicResponse = {
      member: [emptyGroup, linuxGroup].map((group) =>
        Object.fromEntries(
          Object.entries(group).filter(([key]) => !key.startsWith('@'))
        )
      )
    };

    it('reads the public widget endpoint of the playlist and shows the same clusters, without any link', async () => {
      interceptAPIRequest({
        alias: 'getPublicWidget',
        method: Method.GET,
        path: publicWidgetPath,
        response: publicResponse
      });
      initialize({
        isMocked: false,
        isOnPublicPage: true,
        playlistHash: 'abc123'
      });

      const { request } = await waitForRequest('@getPublicWidget');

      expect(request.url.pathname).toBe(
        '/api/latest/it-edition-extensions/monitoring/dashboards/playlists/abc123/dashboards/1/widgets/cluster-widget'
      );
      const linux = await findCluster('Linux');
      expect(await findCluster('Empty')).toBeVisible();
      expect(within(linux).getByText('Hosts: 6')).toBeVisible();
      expect(
        within(linux)
          .getAllByRole('img')
          .map((square) => square.getAttribute('aria-label')?.split(':')[0])
      ).toEqual([
        'web-01',
        'db-01',
        'app-01',
        'web-02',
        'Show the 2 other hosts of Linux in Resources Status'
      ]);
      expect(screen.queryAllByRole('link')).toHaveLength(0);
    });

    it('says when the publisher may no longer share the cluster status', async () => {
      interceptAPIRequest({
        alias: 'getPublicWidget',
        method: Method.GET,
        path: publicWidgetPath,
        response: { code: 403, message: 'Not allowed' },
        statusCode: 403
      });
      initialize({
        isMocked: false,
        isOnPublicPage: true,
        playlistHash: 'abc123'
      });

      // the viewer is anonymous: the publisher is the one refused
      expect(
        await screen.findByText(labelClusterStatusPublisherForbidden)
      ).toBeVisible();
      expect(
        screen.queryByText(labelClusterStatusForbidden)
      ).not.toBeInTheDocument();
    });

    it('tells in the stale banner that the publisher may no longer share the cluster status', async () => {
      respondInTurn(
        [
          { body: publicResponse },
          { body: { code: 403, message: 'Not allowed' }, status: 403 }
        ],
        publicWidgetPath
      );
      const { update } = initialize({
        isMocked: false,
        isOnPublicPage: true,
        playlistHash: 'abc123'
      });

      await findCluster('Linux');
      update({ refreshCount: 1 });

      const alert = await screen.findByRole('alert');
      expect(alert).toHaveTextContent(
        /^The cluster status could not be refreshed\. Last loaded at .+\. The publisher of this playlist can no longer see these host groups$/
      );
    });

    it('says the dashboard has changed when the server answers other host groups than selected', async () => {
      interceptAPIRequest({
        alias: 'getPublicWidget',
        method: Method.GET,
        path: publicWidgetPath,
        // the publisher replaced Empty (5) with another group since the page loaded
        response: {
          member: [
            publicResponse.member[1],
            { ...publicResponse.member[0], id: 7, name: 'Windows' }
          ]
        }
      });
      initialize({
        isMocked: false,
        isOnPublicPage: true,
        playlistHash: 'abc123'
      });

      expect(await findCluster('Linux')).toBeVisible();
      expect(screen.getByText(labelDashboardChanged)).toBeVisible();
      expect(
        screen.queryByRole('region', { name: 'Windows' })
      ).not.toBeInTheDocument();
      expect(
        screen.queryByText(/not available to you/)
      ).not.toBeInTheDocument();
    });

    it('says the dashboard has changed when none of the selected host groups is answered', async () => {
      interceptAPIRequest({
        alias: 'getPublicWidget',
        method: Method.GET,
        path: publicWidgetPath,
        response: {
          member: [{ ...publicResponse.member[0], id: 7, name: 'Windows' }]
        }
      });
      initialize({
        isMocked: false,
        isOnPublicPage: true,
        playlistHash: 'abc123'
      });

      expect(await screen.findByText(labelDashboardChanged)).toBeVisible();
      expect(
        screen.queryByText(labelNoHostGroupAvailable)
      ).not.toBeInTheDocument();
    });

    it('does not offer to open Resources Status in the tooltip', async () => {
      interceptAPIRequest({
        alias: 'getPublicWidget',
        method: Method.GET,
        path: publicWidgetPath,
        response: publicResponse
      });
      initialize({
        isMocked: false,
        isOnPublicPage: true,
        playlistHash: 'abc123'
      });

      await userEvent.hover(
        within(await findCluster('Linux')).getByRole('img', { name: /^db-01:/ })
      );

      expect(await screen.findByRole('tooltip')).toBeVisible();
      expect(
        screen.queryByText('Click to open in Resources Status')
      ).not.toBeInTheDocument();
    });
  });

  describe('empty states', () => {
    it('asks for a dataset without host group selected', async () => {
      initialize({ resources: [] });

      expect(await screen.findByText(labelPreviewRemainsEmpty)).toBeVisible();
    });

    it('tells a selection naming no host group apart, without reading anything', async () => {
      const requested: Array<string> = [];
      interceptRequest(
        Method.GET,
        `**${hostGroupHealthEndpoint}`,
        ({ request }) => {
          requested.push(request.url.toString());

          return HttpResponse.json(healthResponse());
        },
        'getHostGroupHealth'
      );
      initialize({
        isMocked: false,
        resources: [{ resources: 'Lin.*', resourceType: 'host-group' }] as never
      });

      expect(
        await screen.findByText('No valid host group selected')
      ).toBeVisible();
      await delay(300);
      expect(requested).toEqual([]);
    });
  });

  describe('fitting the widget', () => {
    const windowsGroup = {
      ...linuxGroup,
      '@id': '/api/monitoring/host_groups/7/health',
      hosts: linuxGroup.hosts.map((host, index) => ({
        ...host,
        id: 70 + index,
        name: `win-0${index + 1}`
      })),
      id: 7,
      name: 'Windows'
    };
    const twoGroups = selectedHostGroups([
      { id: 3, name: 'Linux' },
      { id: 7, name: 'Windows' }
    ]);

    // A group of `count` hosts, all of them shown.
    const largeGroup = (count: number): typeof linuxGroup => ({
      ...linuxGroup,
      hosts: Array.from({ length: count }, (_, index) => ({
        ...linuxGroup.hosts[index % linuxGroup.hosts.length],
        id: 1000 + index,
        name: `host-${index}`
      })),
      total_hosts: count
    });

    const getGrid = (): HTMLElement =>
      screen.getByTestId('cluster-status-grid');

    const isInFrame = (element: HTMLElement): boolean =>
      element.getBoundingClientRect().bottom <=
      screen.getByTestId('widget-frame').getBoundingClientRect().bottom;

    it('puts the clusters side by side when they would not fit one under the other', async () => {
      initialize({
        resources: twoGroups,
        response: healthResponse([linuxGroup, windowsGroup]),
        size: { height: 170, width: 500 }
      });

      await findCluster('Windows');

      await waitFor(() => {
        expect(getGrid()).toHaveAttribute('data-columns', '2');
      });
      expect(getGrid().scrollHeight).toBeLessThanOrEqual(
        getGrid().clientHeight
      );
      expect(isInFrame(screen.getByTestId('cluster-status-updated-at'))).toBe(
        true
      );
      expect(getGrid()).toHaveAttribute('data-hidden-below', 'false');
    });

    it('stretches the cards to the bottom of the widget', async () => {
      initialize({
        resources: twoGroups,
        response: healthResponse([linuxGroup, windowsGroup]),
        size: { height: 600, width: 400 }
      });

      const windows = await findCluster('Windows');

      await waitFor(() => {
        expect(
          getGrid().getBoundingClientRect().bottom -
            windows.getBoundingClientRect().bottom
        ).toBeLessThan(1);
      });
      expect(getGrid()).toHaveAttribute('data-columns', '1');
    });

    it('takes the largest squares that fit', async () => {
      initialize({
        resources: twoGroups,
        response: healthResponse([linuxGroup, windowsGroup]),
        size: { height: 600, width: 400 }
      });

      const linux = await findCluster('Linux');

      await waitFor(() => {
        expect(getSquare(linux, 'web-01').getBoundingClientRect().width).toBe(
          40
        );
      });
    });

    it('scrolls with the smallest squares when even they do not fit, the update time kept in view', async () => {
      initialize({
        resources: selectedHostGroups([{ id: 3, name: 'Linux' }]),
        response: healthResponse([largeGroup(400)]),
        size: { height: 200, width: 300 }
      });

      await findCluster('Linux');

      await waitFor(() => {
        expect(getGrid()).toHaveAttribute('data-square-size', '16');
      });
      expect(getGrid().scrollHeight).toBeGreaterThan(getGrid().clientHeight);
      expect(
        isInFrame(await screen.findByTestId('cluster-status-updated-at'))
      ).toBe(true);
    });

    it('fades the bottom out while there is more to scroll to', async () => {
      initialize({
        resources: selectedHostGroups([{ id: 3, name: 'Linux' }]),
        response: healthResponse([largeGroup(400)]),
        size: { height: 200, width: 300 }
      });

      await findCluster('Linux');
      await waitFor(() => {
        expect(getGrid()).toHaveAttribute('data-hidden-below', 'true');
      });

      act(() => {
        getGrid().scrollTop = getGrid().scrollHeight;
        getGrid().dispatchEvent(new Event('scroll'));
      });

      await waitFor(() => {
        expect(getGrid()).toHaveAttribute('data-hidden-below', 'false');
      });
    });

    it('lays the clusters out again when the widget is resized', async () => {
      const { update } = initialize({
        resources: twoGroups,
        response: healthResponse([linuxGroup, windowsGroup]),
        size: { height: 600, width: 400 }
      });

      await findCluster('Windows');
      await waitFor(() => {
        expect(getGrid()).toHaveAttribute('data-columns', '1');
      });

      update({ size: { height: 170, width: 500 } });

      await waitFor(() => {
        expect(getGrid()).toHaveAttribute('data-columns', '2');
      });
      expect(getGrid().scrollHeight).toBeLessThanOrEqual(
        getGrid().clientHeight
      );
    });
  });
});
