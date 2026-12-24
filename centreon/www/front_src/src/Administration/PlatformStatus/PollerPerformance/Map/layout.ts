import { groupBy } from 'ramda';

import type { MapLink } from '../models';
import type { Point } from './curve';
import type { ShownDataFlow, ShownNode } from './simplify';

export const nodeSize = { height: 60, width: 220 };
const gap = { x: 190, y: 20 };

export interface Layout {
  height: number;
  // of the top left corner of each node, by id
  positions: Record<string, Point>;
  width: number;
}

// How many links the data goes through before it reaches each node, at most.
const getColumns = ({ links, nodes }: ShownDataFlow): Map<string, number> => {
  const sources = groupBy(({ target }) => target, links);
  const targets = groupBy(({ source }) => source, links);
  const columns = new Map<string, number>();

  const setColumn = (id: string, path: Array<string>): number => {
    const known = columns.get(id);
    if (known !== undefined) {
      return known;
    }
    const newPath = [...path, id];
    // brokers that send to each other must not go round forever
    const before = (sources[id] ?? [])
      .filter(({ source }) => !newPath.includes(source))
      .map(({ source }) => setColumn(source, newPath) + 1);
    const column = Math.max(0, ...before);
    columns.set(id, column);

    return column;
  };
  for (const { id } of nodes) {
    setColumn(id, []);
  }

  // what receives nothing goes next to what it sends to
  for (const { id } of nodes) {
    const after = (targets[id] ?? []).map(
      ({ target }) => columns.get(target) ?? 0
    );
    if (!sources[id] && after.length > 0) {
      columns.set(id, Math.max(0, Math.min(...after) - 1));
    }
  }

  return columns;
};

// The mean row of what sends to a node: nodes in that order cross fewer links.
const getMeanRow = (
  { id }: ShownNode,
  links: Array<MapLink>,
  rows: Map<string, number>
): number => {
  const rowsBefore = links
    .filter(({ source, target }) => target === id && rows.has(source))
    .map(({ source }) => rows.get(source) ?? 0);

  return rowsBefore.length === 0
    ? Number.MAX_SAFE_INTEGER
    : rowsBefore.reduce((total, row) => total + row, 0) / rowsBefore.length;
};

// A column for each step of the data, from left to right.
export const getLayout = (dataFlow: ShownDataFlow): Layout => {
  const { links, nodes } = dataFlow;
  const columnOf = getColumns(dataFlow);
  const columnCount = Math.max(0, ...columnOf.values()) + 1;
  const rows = new Map<string, number>();

  const columns = Array.from({ length: columnCount }, (_, column) => {
    const ordered = nodes
      .filter(({ id }) => columnOf.get(id) === column)
      .map((node) => ({ meanRow: getMeanRow(node, links, rows), node }))
      .sort((first, second) => first.meanRow - second.meanRow)
      .map(({ node }) => node);
    ordered.forEach(({ id }, row) => {
      rows.set(id, row);
    });

    return ordered;
  });

  const getHeight = (count: number): number =>
    count * (nodeSize.height + gap.y) - gap.y;
  const height = Math.max(...columns.map(({ length }) => getHeight(length)));

  return {
    height,
    positions: Object.fromEntries(
      columns.flatMap((column, x) =>
        column.map(({ id }, y) => [
          id,
          {
            x: x * (nodeSize.width + gap.x),
            y:
              (height - getHeight(column.length)) / 2 +
              y * (nodeSize.height + gap.y)
          }
        ])
      )
    ),
    width: columnCount * (nodeSize.width + gap.x) - gap.x
  };
};
