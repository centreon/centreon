import type { DataFlow } from '../models';
import { getLayout } from './layout';

// Links as `source > target`, over the nodes they name.
const toDataFlow = (...links: Array<string>): DataFlow => {
  const pairs = links.map((link) => link.split(' > '));

  return {
    links: pairs.map(([source, target]) => ({
      eventsPerSecond: null,
      isEncrypted: false,
      name: source,
      queuedEvents: null,
      source,
      state: 'unknown',
      target
    })),
    nodes: [...new Set(pairs.flat())].map((id) => ({
      failure: null,
      id,
      isOutdated: false,
      kind: 'broker',
      name: id,
      pollerId: null
    }))
  };
};

// The nodes of each column, from top to bottom.
const getColumns = (dataFlow: DataFlow): Array<Array<string>> => {
  const { positions } = getLayout(dataFlow);
  const abscissas = [
    ...new Set(Object.values(positions).map(({ x }) => x))
  ].sort((first, second) => first - second);

  return abscissas.map((abscissa) =>
    Object.entries(positions)
      .filter(([, { x }]) => x === abscissa)
      .sort(([, first], [, second]) => first.y - second.y)
      .map(([id]) => id)
  );
};

describe('getLayout: ', () => {
  it('puts each node after all that sends to it', () => {
    expect(
      getColumns(
        toDataFlow(
          'engine > broker',
          'broker > rrd',
          'engine > rrd',
          'rrd > files'
        )
      )
    ).toEqual([['engine'], ['broker'], ['rrd'], ['files']]);
  });

  it('puts what receives nothing next to what it sends to', () => {
    expect(
      getColumns(
        toDataFlow('poller > remote', 'remote > central', 'engine > central')
      )
    ).toEqual([['poller'], ['remote', 'engine'], ['central']]);
  });

  it('puts the nodes in the order of what sends to them', () => {
    expect(getColumns(toDataFlow('a > x', 'b > y', 'b > z', 'a > w'))).toEqual([
      ['a', 'b'],
      ['x', 'w', 'y', 'z']
    ]);
  });

  it('gives a place to brokers that send to each other', () => {
    const { height, positions, width } = getLayout(
      toDataFlow('a > b', 'b > a', 'b > c')
    );

    expect(Object.keys(positions)).toHaveLength(3);
    for (const { x, y } of Object.values(positions)) {
      expect(x).toBeLessThan(width);
      expect(y).toBeLessThan(height);
    }
  });

  it('never puts two nodes at the same place', () => {
    const { positions } = getLayout(
      toDataFlow('a > c', 'b > c', 'c > d', 'c > e', 'c > f')
    );
    const places = Object.values(positions).map(({ x, y }) => `${x}:${y}`);

    expect(new Set(places).size).toBe(6);
  });
});
