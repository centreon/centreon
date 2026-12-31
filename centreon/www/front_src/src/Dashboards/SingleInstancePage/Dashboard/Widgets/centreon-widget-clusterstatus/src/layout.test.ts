import { type ClusterShape, getClusterLayout, getGridHeight } from './layout';

const cluster = (
  squareCount: number,
  shape: Partial<ClusterShape> = {}
): ClusterShape => ({
  hasMoreHosts: false,
  hasStoppedPollerLine: false,
  squareCount,
  ...shape
});

describe('getClusterLayout', () => {
  it('puts the clusters side by side when they do not fit one under the other', () => {
    expect(
      getClusterLayout({
        clusters: [cluster(4), cluster(6)],
        height: 150,
        width: 470
      })
    ).toEqual({ columns: 2, squareSize: 32 });
  });

  it('keeps one column and the largest squares when there is room', () => {
    expect(
      getClusterLayout({ clusters: [cluster(10)], height: 600, width: 400 })
    ).toEqual({ columns: 1, squareSize: 40 });
  });

  it('never makes a card narrower than it can be read', () => {
    expect(
      getClusterLayout({
        clusters: [cluster(4), cluster(4), cluster(4)],
        height: 80,
        width: 300
      }).columns
    ).toBe(1);
  });

  it('falls back to the smallest squares on the most columns when nothing fits', () => {
    expect(
      getClusterLayout({
        clusters: [cluster(2000), cluster(2000)],
        height: 200,
        width: 900
      })
    ).toEqual({ columns: 2, squareSize: 16 });
  });

  it('steps the squares down when asked, never below the smallest', () => {
    const clusters = [cluster(4), cluster(6)];

    expect(
      getClusterLayout({ clusters, height: 150, shrink: 1, width: 470 })
    ).toEqual({ columns: 2, squareSize: 28 });
    expect(
      getClusterLayout({ clusters, height: 150, shrink: 10, width: 470 })
    ).toEqual({ columns: 2, squareSize: 16 });
  });

  it('answers a default before the widget is measured', () => {
    expect(
      getClusterLayout({ clusters: [cluster(4)], height: 0, width: 0 })
    ).toEqual({ columns: 1, squareSize: 24 });
  });
});

describe('getGridHeight', () => {
  it('counts the stopped-poller line, the +N tile and an empty cluster', () => {
    const base = getGridHeight({
      clusters: [cluster(4)],
      columns: 1,
      squareSize: 24,
      width: 400
    });

    expect(
      getGridHeight({
        clusters: [cluster(4, { hasStoppedPollerLine: true })],
        columns: 1,
        squareSize: 24,
        width: 400
      })
    ).toBe(base + 24);
    expect(
      getGridHeight({
        clusters: [cluster(0)],
        columns: 1,
        squareSize: 24,
        width: 400
      })
    ).toBe(base - 4);
    // 14 squares fill the row: the +N tile takes a second one
    expect(
      getGridHeight({
        clusters: [cluster(14, { hasMoreHosts: true })],
        columns: 1,
        squareSize: 24,
        width: 400
      })
    ).toBe(base + 28);
  });

  it('sizes a row of cards by its tallest card', () => {
    expect(
      getGridHeight({
        clusters: [cluster(1), cluster(40), cluster(1)],
        columns: 2,
        squareSize: 24,
        width: 400
      })
    ).toBe(
      getGridHeight({
        clusters: [cluster(40)],
        columns: 1,
        squareSize: 24,
        width: 196
      }) +
        8 +
        getGridHeight({
          clusters: [cluster(1)],
          columns: 1,
          squareSize: 24,
          width: 196
        })
    );
  });
});
