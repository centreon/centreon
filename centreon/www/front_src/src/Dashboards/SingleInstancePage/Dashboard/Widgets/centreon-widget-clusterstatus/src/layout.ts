// Square sizes in px, largest first, each with its Tailwind class written out
// in full for Tailwind to find it.
export const squareSizes = [40, 32, 28, 24, 20, 16] as const;

export type SquareSize = (typeof squareSizes)[number];

export const squareSizeClasses: Record<SquareSize, string> = {
  16: 'size-4',
  20: 'size-5',
  24: 'size-6',
  28: 'size-7',
  32: 'size-8',
  40: 'size-10'
};

// Below this width a card would cut its name and state.
export const minCardWidth = 200;

// The gaps of the grid (gap-2) and of the squares (gap-1).
const cardGap = 8;
const squareGap = 4;
// p-2 and a 1 px border on both sides.
const cardPadding = 18;
// Name line, summary line and their gaps (gap-1).
const cardHeader = 50;
// The stopped-poller line and its gap.
const stoppedPollerLine = 24;
// The "no host to display" line.
const noHostLine = 20;
// The "+N" tile, about two squares wide.
const moreHostsTileWidth = 2;

export interface ClusterShape {
  hasStoppedPollerLine: boolean;
  // Squares shown, the "+N" tile excluded.
  squareCount: number;
  hasMoreHosts: boolean;
}

export interface ClusterLayout {
  columns: number;
  squareSize: SquareSize;
}

const getCardHeight = ({
  cluster,
  squareSize,
  width
}: {
  cluster: ClusterShape;
  squareSize: SquareSize;
  width: number;
}): number => {
  const fixed =
    cardPadding +
    cardHeader +
    (cluster.hasStoppedPollerLine ? stoppedPollerLine : 0);
  const tiles =
    cluster.squareCount + (cluster.hasMoreHosts ? moreHostsTileWidth : 0);

  if (tiles === 0) {
    return fixed + noHostLine;
  }

  const perRow = Math.max(
    Math.floor((width - cardPadding + squareGap) / (squareSize + squareGap)),
    1
  );
  const rows = Math.ceil(tiles / perRow);

  return fixed + rows * squareSize + (rows - 1) * squareGap;
};

export const getGridHeight = ({
  clusters,
  columns,
  squareSize,
  width
}: {
  clusters: Array<ClusterShape>;
  columns: number;
  squareSize: SquareSize;
  width: number;
}): number => {
  const cardWidth = (width - (columns - 1) * cardGap) / columns;
  const rowHeights: Array<number> = [];

  clusters.forEach((cluster, index) => {
    const row = Math.floor(index / columns);
    rowHeights[row] = Math.max(
      rowHeights[row] ?? 0,
      getCardHeight({ cluster, squareSize, width: cardWidth })
    );
  });

  return (
    rowHeights.reduce((sum, height) => sum + height, 0) +
    (rowHeights.length - 1) * cardGap
  );
};

// The largest squares with which every cluster fits in the space, on as few
// columns as they need; else the smallest squares on the most columns, to
// scroll as little as possible. `shrink` steps the size further down, when
// the rendered cards came out taller than this estimate.
export const getClusterLayout = ({
  clusters,
  height,
  shrink = 0,
  width
}: {
  clusters: Array<ClusterShape>;
  height: number;
  shrink?: number;
  width: number;
}): ClusterLayout => {
  const maxColumns = Math.max(
    Math.min(
      clusters.length,
      Math.floor((width + cardGap) / (minCardWidth + cardGap))
    ),
    1
  );
  const smallest = squareSizes[squareSizes.length - 1];

  if (clusters.length === 0 || width <= 0 || height <= 0) {
    return { columns: 1, squareSize: 24 };
  }

  for (const [index, squareSize] of squareSizes.entries()) {
    for (let columns = 1; columns <= maxColumns; columns += 1) {
      if (getGridHeight({ clusters, columns, squareSize, width }) <= height) {
        return {
          columns,
          squareSize:
            squareSizes[Math.min(index + shrink, squareSizes.length - 1)]
        };
      }
    }
  }

  return { columns: maxColumns, squareSize: smallest };
};
