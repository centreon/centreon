import {
  blurCanvas,
  captureDashboardThumbnail,
  getThumbnailArea,
  getThumbnailSize,
  isNodeInThumbnail,
  thumbnailExcludeAttribute
} from './dashboardThumbnail';

const element = (html: string): Element => {
  const wrapper = document.createElement('div');
  wrapper.innerHTML = html;

  return wrapper.firstElementChild as Element;
};

// A canvas, black on its left half and white on its right half.
const createHalfBlackCanvas = (): HTMLCanvasElement => {
  const canvas = document.createElement('canvas');
  canvas.width = 60;
  canvas.height = 30;
  const context = canvas.getContext('2d') as CanvasRenderingContext2D;
  context.fillStyle = 'white';
  context.fillRect(0, 0, 60, 30);
  context.fillStyle = 'black';
  context.fillRect(0, 0, 30, 30);

  return canvas;
};

const getRed = (canvas: HTMLCanvasElement, x: number, y: number): number =>
  (canvas.getContext('2d') as CanvasRenderingContext2D).getImageData(x, y, 1, 1)
    .data[0];

const toCanvas = async (blob: Blob): Promise<HTMLCanvasElement> => {
  const image = await createImageBitmap(blob);
  const canvas = document.createElement('canvas');
  canvas.width = image.width;
  canvas.height = image.height;
  (canvas.getContext('2d') as CanvasRenderingContext2D).drawImage(image, 0, 0);

  return canvas;
};

describe('Dashboard thumbnail', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  describe('isNodeInThumbnail', () => {
    it('keeps the widgets content', () => {
      expect(isNodeInThumbnail(element('<div class="widget">x</div>'))).toBe(
        true
      );
      expect(isNodeInThumbnail(document.createTextNode('text'))).toBe(true);
    });

    it('leaves out the widget chrome, the resize handles and the drag placeholder', () => {
      expect(
        isNodeInThumbnail(element(`<div ${thumbnailExcludeAttribute}></div>`))
      ).toBe(false);
      expect(
        isNodeInThumbnail(
          element(
            '<span class="react-resizable-handle react-resizable-handle-se"></span>'
          )
        )
      ).toBe(false);
      expect(
        isNodeInThumbnail(
          element('<div class="react-grid-item react-grid-placeholder"></div>')
        )
      ).toBe(false);
    });
  });

  describe('getThumbnailArea', () => {
    it('captures the top of the grid over its whole width, in the card ratio', () => {
      expect(getThumbnailArea({ width: 1200 })).toEqual({
        height: 900,
        left: 0,
        top: 0,
        width: 1200
      });
    });
  });

  describe('getThumbnailSize', () => {
    it('makes thumbnails at most 480px wide, in the card ratio', () => {
      expect(getThumbnailSize({ width: 1200 })).toEqual({
        height: 360,
        width: 480
      });
      expect(getThumbnailSize({ width: 300 })).toEqual({
        height: 225,
        width: 300
      });
    });
  });

  describe('blurCanvas', () => {
    [true, false].forEach((supportsFilter) => {
      it(`blurs the picture ${supportsFilter ? 'with a canvas filter' : 'by downscaling it, without canvas filters'}`, () => {
        const blurred = blurCanvas(createHalfBlackCanvas(), supportsFilter);

        expect([blurred.width, blurred.height]).toEqual([60, 30]);
        // The edge between black and white is no longer sharp.
        expect(getRed(blurred, 29, 15)).toBeGreaterThan(0);
        expect(getRed(blurred, 30, 15)).toBeLessThan(255);
      });
    });
  });

  describe('captureDashboardThumbnail', () => {
    it('captures nothing when there is no grid', async () => {
      expect(
        await captureDashboardThumbnail({
          backgroundColor: 'white',
          grid: null
        })
      ).toBeNull();
    });

    it('captures a small blurred picture of the first screen, without the widget chrome', async () => {
      const grid = document.createElement('div');
      grid.className = 'react-grid-layout';
      grid.style.cssText =
        'position: relative; width: 1200px; height: 2000px; background: white';
      grid.innerHTML = `
        <div class="react-grid-item" style="position: absolute; left: 0; top: 0; width: 600px; height: 450px; background: rgb(0, 0, 255)">
          <div ${thumbnailExcludeAttribute} style="position: absolute; right: 0; top: 0; width: 200px; height: 200px; background: rgb(255, 0, 0)"></div>
        </div>
        <div class="react-grid-item" style="position: absolute; left: 0; top: 1500px; width: 1200px; height: 400px; background: rgb(0, 128, 0)"></div>`;
      document.body.appendChild(grid);

      const blob = await captureDashboardThumbnail({
        backgroundColor: 'white',
        grid
      });
      grid.remove();

      const picture = await toCanvas(blob as Blob);
      const pixel = (x: number, y: number): Array<number> =>
        Array.from(
          (picture.getContext('2d') as CanvasRenderingContext2D).getImageData(
            x,
            y,
            1,
            1
          ).data
        ).slice(0, 3);

      expect([picture.width, picture.height]).toEqual([480, 360]);
      // The widget, with no trace of its chrome (top right of it).
      expect(pixel(120, 90)).toEqual([0, 0, 255]);
      expect(pixel(220, 30)).toEqual([0, 0, 255]);
      // The background, and nothing of the widget below the first screen.
      expect(pixel(400, 300)).toEqual([255, 255, 255]);
    });
  });
});
