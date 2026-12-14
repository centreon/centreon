import { lt } from 'ramda';
import type { LayoutItem } from 'react-grid-layout';

const minColumns = 1;
const breakpoint = 768;

// Space between the grid edges, outlined while editing, and the widgets.
export const gridPadding = 4;

export const rowHeight = 64;
export const maxColumns = 24;

export const getIsSmallScreenSize = (): boolean =>
  lt(window.innerWidth, breakpoint);

export const getColumnsFromScreenSize = (): number =>
  getIsSmallScreenSize() ? minColumns : maxColumns;

export const getLayout = <T extends LayoutItem>(layout: Array<T>): Array<T> => {
  const isSmallScreenSize = getIsSmallScreenSize();
  if (!isSmallScreenSize) {
    return layout;
  }

  return layout
    .sort((a, b) => a.x + a.y - (b.x + b.y))
    .map((widget) => ({
      ...widget,
      w: 1
    }));
};
