import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { labelConnectionsDown } from '../../BrokerStatistics/translatedLabels';
import {
  labelDataFlow,
  labelNextPage,
  labelNoPollerFound,
  labelPollers,
  labelSearchPoller
} from '../translatedLabels';
import initialize from './initialize';
import { largePlatform } from './largePlatform';

const getMap = (): Promise<HTMLElement> =>
  screen.findByRole('region', { name: labelDataFlow });

const getCards = (map: HTMLElement): Array<string | null> =>
  within(map)
    .getAllByRole('button')
    .map((card) => card.getAttribute('aria-label'));

const getRowCount = (container: HTMLElement): number =>
  within(container).getAllByRole('row').length - 1;

describe('Poller Performance of a large platform: ', () => {
  it('draws the pollers of each remote server as one, but those with a problem', async () => {
    initialize({ response: largePlatform });
    const cards = getCards(await getMap());

    expect(cards.filter((name) => name?.includes('pollers'))).toEqual([
      'Show the list: 33 pollers (Remote 2)',
      ...[3, 4, 5, 6, 7].map((id) => `Show the list: 35 pollers (Remote ${id})`)
    ]);
    expect(cards).toEqual(
      expect.arrayContaining([
        'Show the performance of Poller 120 (module-120)',
        'Show the performance of Remote 2',
        'Show the performance of Central (master-1)'
      ])
    );
    // the central in detail, six remote servers, their groups and two pollers
    expect(cards).toHaveLength(3 + 6 + 6 + 2);
  });

  it('lists the pollers of a group in the panel, and goes back to them', async () => {
    initialize({ response: largePlatform });
    await userEvent.click(
      within(await getMap()).getByRole('button', {
        name: 'Show the list: 33 pollers (Remote 2)'
      })
    );

    const list = await screen.findByRole('complementary', {
      name: 'Pollers that send to Remote 2'
    });
    expect(window.location.search).toBe('?sendsTo=2');
    expect(getRowCount(list)).toBe(25);
    // the 35 of them, whatever the map shows
    expect(within(list).getByText('1-25 of 35')).toBeVisible();

    await userEvent.click(
      within(list).getByRole('button', { name: labelNextPage })
    );
    expect(getRowCount(list)).toBe(10);
    await userEvent.click(
      within(list).getByRole('button', { name: 'Poller 134' })
    );

    await screen.findByRole('complementary', { name: 'Poller 134' });
    // out of its group once selected
    expect(
      within(await getMap()).getByRole('button', {
        name: 'Show the performance of Poller 134 (module-134)'
      })
    ).toHaveAttribute('aria-current', 'true');

    window.history.back();
    await screen.findByRole('complementary', {
      name: 'Pollers that send to Remote 2'
    });
  });

  it('shows on its card what is wrong with a server that still runs', async () => {
    initialize({
      response: {
        ...largePlatform,
        links: largePlatform.links.map((link) =>
          link.source === 'master-2' && link.target === 'sql-2'
            ? { ...link, state: 'disconnected' }
            : link
        )
      }
    });

    const card = within(await getMap()).getByRole('button', {
      name: 'Show the performance of Remote 2'
    });
    expect(card).toHaveTextContent(labelConnectionsDown);
    expect(card).toHaveAccessibleDescription(labelConnectionsDown);
  });

  it('keeps on its line the worst of the links of a server', async () => {
    const second = {
      ...largePlatform.links[0],
      name: 'second',
      source: 'rrd-2',
      target: 'master-1'
    };
    initialize({
      response: {
        ...largePlatform,
        links: [
          ...largePlatform.links,
          second,
          { ...second, name: 'third', state: 'disconnected' }
        ]
      }
    });

    const map = await getMap();
    expect(map.querySelectorAll('[data-health="down"]')).toHaveLength(
      // the two stopped pollers have theirs
      3
    );
  });

  it('groups the pollers that send to two servers, and those that send to one that is unknown', async () => {
    const isAmong =
      (first: number, last: number) =>
      ({ source }: { source: string }): boolean => {
        const id = Number(source.replace('module-', ''));

        return id >= first && id <= last;
      };
    const outside = (address: string): object => ({
      id: `server-${address}`,
      is_outdated: false,
      kind: 'server',
      name: address
    });
    initialize({
      response: {
        ...largePlatform,
        links: [
          ...largePlatform.links.map((link) => {
            const address = isAmong(200, 234)(link)
              ? '203.0.113.1:5669'
              : isAmong(300, 334)(link)
                ? '203.0.113.2:5669'
                : null;

            return address ? { ...link, target: `server-${address}` } : link;
          }),
          ...largePlatform.links
            .filter(isAmong(400, 434))
            .map((link) => ({ ...link, name: 'other', target: 'master-6' }))
        ],
        nodes: [
          ...largePlatform.nodes,
          outside('203.0.113.1:5669'),
          outside('203.0.113.2:5669')
        ]
      }
    });
    const map = await getMap();

    expect(getCards(map).filter((name) => name?.includes('pollers'))).toEqual(
      expect.arrayContaining([
        'Show the list: 35 pollers (203.0.113.1:5669)',
        'Show the list: 35 pollers (203.0.113.2:5669)',
        'Show the list: 35 pollers (Remote 5, Remote 6)'
      ])
    );

    await userEvent.click(
      within(map).getByRole('button', {
        name: 'Show the list: 35 pollers (203.0.113.2:5669)'
      })
    );

    const list = await screen.findByRole('complementary', {
      name: 'Pollers that send to 203.0.113.2:5669'
    });
    expect(within(list).getByText('1-25 of 35')).toBeVisible();
    expect(
      within(list).getByRole('button', { name: 'Poller 300' })
    ).toBeVisible();
  });

  it('lists the same pollers from the full view of one of the servers they send to', async () => {
    const otherLinks = largePlatform.links
      .filter(({ target }) => target === 'master-5')
      .filter(({ source }) => /^module-\d{3}$/.test(source))
      .map((link) => ({ ...link, name: 'other', target: 'master-6' }));
    initialize({
      query: '?poller=5&view=full',
      response: {
        ...largePlatform,
        links: [...largePlatform.links, ...otherLinks]
      }
    });

    await userEvent.click(
      await within(await getMap()).findByRole('button', {
        name: 'Show the list: 35 pollers (Remote 5, Remote 6)'
      })
    );

    const list = await screen.findByRole('complementary', {
      name: 'Pollers that send to Remote 5, Remote 6'
    });
    expect(within(list).getByText('1-25 of 35')).toBeVisible();
    expect(list).toHaveFocus();

    // what opened it is gone with the full view
    await userEvent.keyboard('{Escape}');
    await waitFor(() => expect(list).not.toBeInTheDocument());
    expect(document.body).not.toHaveFocus();
  });

  it('keeps the remote servers apart in the full view of the central', async () => {
    const directIds = Array.from({ length: 12 }, (_, index) => 901 + index);
    const [sample] = largePlatform.pollers.slice(-1);
    initialize({
      query: '?poller=1&view=full',
      response: {
        ...largePlatform,
        links: [
          ...largePlatform.links,
          ...directIds.map((id) => ({
            ...largePlatform.links[0],
            name: `module-${id}`,
            source: `module-${id}`,
            target: 'master-1'
          }))
        ],
        nodes: [
          ...largePlatform.nodes,
          ...directIds.map((id) => ({
            id: `module-${id}`,
            is_outdated: false,
            kind: 'engine',
            name: `module-${id}`,
            poller_id: id
          }))
        ],
        pollers: [
          ...largePlatform.pollers,
          ...directIds.map((id) => ({ ...sample, id, name: `Poller ${id}` }))
        ]
      }
    });

    const map = await getMap();
    await within(map).findByRole('button', {
      name: 'Show the list: 12 pollers (Central)'
    });
    expect(
      getCards(map).filter((name) => /Remote \d/.test(name ?? ''))
    ).toHaveLength(6);
  });

  it('does not take a poller that never connected for a failed connection', async () => {
    initialize({
      response: {
        ...largePlatform,
        links: largePlatform.links.map((link) =>
          link.source === 'module-101' ? { ...link, state: 'unknown' } : link
        ),
        pollers: largePlatform.pollers.map((poller) =>
          poller.id === 101 ? { ...poller, state: 'unknown' } : poller
        )
      }
    });

    const card = within(await getMap()).getByRole('button', {
      name: 'Show the performance of Poller 101 (module-101)'
    });
    expect(card).toHaveTextContent('Unknown');
    expect(card).not.toHaveTextContent(labelConnectionsDown);
  });

  it('dims nothing once the card pointed at has left the map', async () => {
    initialize({ query: '?poller=2&view=full', response: largePlatform });
    const card = await within(await getMap()).findByRole('button', {
      name: 'Show the performance of Poller 120 (module-120)'
    });

    await userEvent.hover(card);
    await userEvent.click(card);

    await screen.findByRole('heading', { name: 'Poller 120' });
    for (const shown of within(await getMap()).getAllByRole('button')) {
      expect(shown).not.toHaveClass('opacity-30');
    }

    await userEvent.unhover(within(await getMap()).getAllByRole('button')[0]);
    act(() => window.history.back());
    await screen.findByRole('heading', { name: 'Remote 2' });
    await waitFor(() =>
      expect(document.querySelectorAll('button.opacity-30')).toHaveLength(0)
    );
  });

  it('finds a poller by its name, or by its remote server', async () => {
    initialize({ response: largePlatform });
    const table = await screen.findByRole('region', { name: labelPollers });
    expect(within(table).getByText('1-25 of 217')).toBeVisible();
    const search = within(table).getByPlaceholderText(labelSearchPoller);

    await userEvent.type(search, 'poller 21');
    // from 210 to 219
    await waitFor(() => expect(getRowCount(table)).toBe(10));

    await userEvent.clear(search);
    await userEvent.type(search, 'remote 3');
    // the remote server and its pollers
    expect(await within(table).findByText('1-25 of 36')).toBeVisible();

    await userEvent.clear(search);
    await userEvent.type(search, 'nowhere');
    expect(await within(table).findByText(labelNoPollerFound)).toBeVisible();
  });
});
