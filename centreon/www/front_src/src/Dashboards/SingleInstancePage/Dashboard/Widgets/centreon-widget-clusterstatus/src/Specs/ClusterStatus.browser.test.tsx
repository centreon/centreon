import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { labelPreviewRemainsEmpty } from '../../../translatedLabels';
import {
  labelClusterStatusError,
  labelNoHostGroupAvailable,
  labelNoHostToDisplay,
  labelNotAvailableOnPublicPage
} from '../translatedLabels';
import initialize from './initialize';
import {
  emptyGroup,
  healthResponse,
  linuxGroup,
  selectedHostGroups
} from './utils';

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
        await screen.findByText('Host groups not available to you: 1')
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
        screen.queryByText(/Host groups not available/)
      ).not.toBeInTheDocument();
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

    it('paints the hue of the worst problem, lighter when fewer services are affected', async () => {
      initialize();

      const linux = await findCluster('Linux');
      const background = (name: string): string =>
        getComputedStyle(getSquare(linux, name)).backgroundColor;

      expect(background('web-01')).not.toBe('rgba(0, 0, 0, 0)');
      expect(background('db-01')).not.toBe('rgba(0, 0, 0, 0)');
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

  describe('empty states', () => {
    it('asks for a dataset without host group selected', async () => {
      initialize({ resources: [] });

      expect(await screen.findByText(labelPreviewRemainsEmpty)).toBeVisible();
    });

    it('is not available on public pages', async () => {
      initialize({ isOnPublicPage: true });

      expect(
        await screen.findByText(labelNotAvailableOnPublicPage)
      ).toBeVisible();
    });
  });
});
