import { toCanvas } from 'html-to-image';

// Set on the widget chrome (overlay, menus) to leave it out of thumbnails.
export const thumbnailExcludeAttribute = 'data-thumbnail-exclude';

const excludedSelectors = [
  `[${thumbnailExcludeAttribute}]`,
  '.react-resizable-handle',
  '.react-grid-placeholder'
];

// The library cards show thumbnails in 4:3, at most 480px wide. They are
// drawn 80px wide then enlarged and smoothed: the layout and colors of the
// dashboard are recognizable, its text is not.
const thumbnailRatio = 4 / 3;
const maxThumbnailWidth = 480;
const previewWidth = 80;
const smoothingBlurRadius = 3;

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

// The size the dashboard is drawn at before being enlarged.
export const getPreviewSize = ({ width }: { width: number }): Size =>
  getThumbnailSize({ width: Math.min(width, previewWidth) });

// Enlarges the small preview to the thumbnail size, smoothed, and blurred
// where canvas filters are supported to hide the enlarged pixels.
export const enlargePreview = (
  preview: HTMLCanvasElement,
  size: Size,
  supportsFilter = 'filter' in CanvasRenderingContext2D.prototype
): HTMLCanvasElement => {
  const canvas = createCanvas(size);
  const context = canvas.getContext('2d');

  if (!context) {
    return preview;
  }

  context.imageSmoothingEnabled = true;
  context.imageSmoothingQuality = 'high';

  // Drawn past the edges by the reach of the blur, which would otherwise mix
  // the transparent outside into them.
  const bleed = supportsFilter ? smoothingBlurRadius * 3 : 0;

  if (supportsFilter) {
    context.filter = `blur(${smoothingBlurRadius}px)`;
  }

  context.drawImage(
    preview,
    -bleed,
    -bleed,
    canvas.width + bleed * 2,
    canvas.height + bleed * 2
  );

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

// A blurred preview of the first screen of the grid, without the widget
// chrome. Null when there is no grid to capture.
export const captureDashboardThumbnail = async ({
  backgroundColor,
  grid
}: CaptureDashboardThumbnailProps): Promise<Blob | null> => {
  const width = grid?.getBoundingClientRect().width ?? 0;

  if (!grid || width <= 0) {
    return null;
  }

  const area = getThumbnailArea({ width });
  const previewSize = getPreviewSize({ width });

  const preview = await toCanvas(grid, {
    backgroundColor,
    filter: isNodeInThumbnail,
    height: area.height,
    pixelRatio: previewSize.width / area.width,
    skipFonts: true,
    width: area.width
  });

  return toPngBlob(enlargePreview(preview, getThumbnailSize({ width })));
};
