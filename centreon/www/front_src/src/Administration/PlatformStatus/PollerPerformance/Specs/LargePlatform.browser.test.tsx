import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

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
