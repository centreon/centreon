import { toCanvas } from 'html-to-image';

// Set on the widget chrome (overlay, menus) to leave it out of thumbnails.
export const thumbnailExcludeAttribute = 'data-thumbnail-exclude';

const excludedSelectors = [
  `[${thumbnailExcludeAttribute}]`,
  '.react-resizable-handle',
  '.react-grid-placeholder'
];

// The library cards show thumbnails in 4:3, at most 480px wide, blurred:
// the layout of the dashboard is recognizable, not its details.
const thumbnailRatio = 4 / 3;
const maxThumbnailWidth = 480;
const blurRadius = 2;
// Without canvas filters: drawn this many times smaller, then enlarged.
const fallbackDownscale = 6;

export interface Area {
  height: number;
  left: number;
  top: number;
  width: number;
}

interface Size {
  height: number;
  width: number;
}

// Whether a node is drawn in the thumbnail: the widget chrome is not.
export const isNodeInThumbnail = (node: Node): boolean =>
  !(node instanceof Element) ||
  !excludedSelectors.some((selector) => node.matches(selector));

// The first screen of the dashboard: the top of the grid, over its whole
// width, in the card ratio.
export const getThumbnailArea = ({ width }: { width: number }): Area => ({
  height: width / thumbnailRatio,
  left: 0,
  top: 0,
  width
});

export const getThumbnailSize = ({ width }: { width: number }): Size => {
  const thumbnailWidth = Math.min(width, maxThumbnailWidth);

  return {
    height: Math.round(thumbnailWidth / thumbnailRatio),
    width: Math.round(thumbnailWidth)
  };
};

const createCanvas = ({ height, width }: Size): HTMLCanvasElement => {
  const canvas = document.createElement('canvas');
  canvas.height = height;
  canvas.width = width;

  return canvas;
};

export const blurCanvas = (
  source: HTMLCanvasElement,
  supportsFilter = 'filter' in CanvasRenderingContext2D.prototype
): HTMLCanvasElement => {
  const canvas = createCanvas(source);
  const context = canvas.getContext('2d');

  if (!context) {
    return source;
  }

  if (supportsFilter) {
    context.filter = `blur(${blurRadius}px)`;
    context.drawImage(source, 0, 0);

    return canvas;
  }

  const small = createCanvas({
    height: Math.max(1, Math.round(source.height / fallbackDownscale)),
    width: Math.max(1, Math.round(source.width / fallbackDownscale))
  });
  small.getContext('2d')?.drawImage(source, 0, 0, small.width, small.height);

  context.imageSmoothingEnabled = true;
  context.imageSmoothingQuality = 'high';
  context.drawImage(small, 0, 0, canvas.width, canvas.height);

  return canvas;
};

const toPngBlob = (canvas: HTMLCanvasElement): Promise<Blob | null> =>
  new Promise((resolve) => {
    canvas.toBlob(resolve, 'image/png');
  });

interface CaptureDashboardThumbnailProps {
  backgroundColor: string;
  grid: HTMLElement | null;
}

// A small, blurred picture of the first screen of the grid, without the
// widget chrome. Null when there is no grid to capture.
export const captureDashboardThumbnail = async ({
  backgroundColor,
  grid
}: CaptureDashboardThumbnailProps): Promise<Blob | null> => {
  const width = grid?.getBoundingClientRect().width ?? 0;

  if (!grid || width <= 0) {
    return null;
  }

  const area = getThumbnailArea({ width });
  const size = getThumbnailSize({ width });

  const picture = await toCanvas(grid, {
    backgroundColor,
    filter: isNodeInThumbnail,
    height: area.height,
    pixelRatio: size.width / area.width,
    skipFonts: true,
    width: area.width
  });

  return toPngBlob(blurCanvas(picture));
};
