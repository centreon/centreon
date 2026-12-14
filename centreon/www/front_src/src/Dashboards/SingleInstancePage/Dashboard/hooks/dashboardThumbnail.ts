import { toBlob } from 'html-to-image';
import { isEmpty } from 'ramda';

// Set on the widget chrome (overlay, menus) to leave it out of thumbnails.
export const thumbnailExcludeAttribute = 'data-thumbnail-exclude';

const excludedSelectors = [
  `[${thumbnailExcludeAttribute}]`,
  '.react-resizable-handle',
  '.react-grid-placeholder'
];

// The library cards show thumbnails in 4:3.
const thumbnailRatio = 4 / 3;
const thumbnailPadding = 8;
const maxThumbnailWidth = 1024;

export interface Area {
  height: number;
  left: number;
  top: number;
  width: number;
}

// Whether a node is drawn in the thumbnail: the widget chrome is not.
export const isNodeInThumbnail = (node: Node): boolean =>
  !(node instanceof Element) ||
  !excludedSelectors.some((selector) => node.matches(selector));

interface GetThumbnailAreaProps {
  container: Pick<Area, 'height' | 'width'>;
  items: Array<Area>;
}

// The area of the grid to capture, relative to it: the placed widgets with
// a small margin, widened or lengthened towards the card ratio.
export const getThumbnailArea = ({
  container,
  items
}: GetThumbnailAreaProps): Area => {
  if (isEmpty(items)) {
    return {
      height: Math.min(container.height, container.width / thumbnailRatio),
      left: 0,
      top: 0,
      width: container.width
    };
  }

  const left = Math.max(
    0,
    Math.min(...items.map((item) => item.left)) - thumbnailPadding
  );
  const top = Math.max(
    0,
    Math.min(...items.map((item) => item.top)) - thumbnailPadding
  );
  const right = Math.min(
    container.width,
    Math.max(...items.map((item) => item.left + item.width)) + thumbnailPadding
  );
  const bottom =
    Math.max(...items.map((item) => item.top + item.height)) + thumbnailPadding;

  const width = right - left;
  const height = bottom - top;

  // Too wide: lengthen downwards, on the background.
  if (width / height > thumbnailRatio) {
    return { height: width / thumbnailRatio, left, top, width };
  }

  // Too tall: widen on both sides, within the grid.
  const wantedWidth = height * thumbnailRatio;
  const grownRight = Math.min(
    container.width,
    Math.max(0, left - (wantedWidth - width) / 2) + wantedWidth
  );
  const grownLeft = Math.max(0, grownRight - wantedWidth);

  return { height, left: grownLeft, top, width: grownRight - grownLeft };
};

const getRelativeArea = (element: Element, container: DOMRect): Area => {
  const { height, left, top, width } = element.getBoundingClientRect();

  return {
    height,
    left: left - container.left,
    top: top - container.top,
    width
  };
};

interface CaptureDashboardThumbnailProps {
  backgroundColor: string;
  grid: HTMLElement;
}

// A picture of the placed widgets of the grid, without their chrome.
export const captureDashboardThumbnail = ({
  backgroundColor,
  grid
}: CaptureDashboardThumbnailProps): Promise<Blob | null> => {
  const gridBox = grid.getBoundingClientRect();
  const items = Array.from(
    grid.querySelectorAll('.react-grid-item:not(.react-grid-placeholder)')
  ).map((item) => getRelativeArea(item, gridBox));

  const area = getThumbnailArea({ container: gridBox, items });

  return toBlob(grid, {
    backgroundColor,
    filter: isNodeInThumbnail,
    height: area.height,
    pixelRatio: Math.min(
      window.devicePixelRatio || 1,
      maxThumbnailWidth / area.width
    ),
    skipFonts: true,
    style: {
      transform: `translate(${-area.left}px, ${-area.top}px)`,
      transformOrigin: 'top left'
    },
    width: area.width
  });
};
