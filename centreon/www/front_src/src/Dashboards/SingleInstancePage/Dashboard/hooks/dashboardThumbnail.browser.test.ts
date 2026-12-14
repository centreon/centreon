import {
  captureDashboardThumbnail,
  enlargePreview,
  getPreviewSize,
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

const getAlpha = (canvas: HTMLCanvasElement, x: number, y: number): number =>
  (canvas.getContext('2d') as CanvasRenderingContext2D).getImageData(x, y, 1, 1)
    .data[3];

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

  describe('getPreviewSize', () => {
    it('draws the dashboard 80px wide before enlarging it', () => {
      expect(getPreviewSize({ width: 1200 })).toEqual({
        height: 60,
        width: 80
      });
      expect(getPreviewSize({ width: 60 })).toEqual({ height: 45, width: 60 });
    });
  });

  describe('enlargePreview', () => {
    [true, false].forEach((supportsFilter) => {
      it(`enlarges the preview, smoothed, ${supportsFilter ? 'with' : 'without'} canvas filters`, () => {
        const enlarged = enlargePreview(
          createHalfBlackCanvas(),
          { height: 360, width: 480 },
          supportsFilter
        );

        expect([enlarged.width, enlarged.height]).toEqual([480, 360]);
        // The edge between black and white is no longer sharp.
        expect(getRed(enlarged, 238, 180)).toBeGreaterThan(0);
        expect(getRed(enlarged, 241, 180)).toBeLessThan(255);
      });
    });

    it('keeps the edges opaque when blurring', () => {
      const enlarged = enlargePreview(
        createHalfBlackCanvas(),
        { height: 360, width: 480 },
        true
      );

      expect([
        getAlpha(enlarged, 0, 0),
        getAlpha(enlarged, 479, 0),
        getAlpha(enlarged, 0, 359),
        getAlpha(enlarged, 479, 359)
      ]).toEqual([255, 255, 255, 255]);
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

    it('captures a blurred preview of the first screen, without the widget chrome nor fine details', async () => {
      const grid = document.createElement('div');
      grid.className = 'react-grid-layout';
      grid.style.cssText =
        'position: relative; width: 1200px; height: 2000px; background: white';
      grid.innerHTML = `
        <div class="react-grid-item" style="position: absolute; left: 0; top: 0; width: 600px; height: 450px; background: rgb(0, 0, 255)">
          <div ${thumbnailExcludeAttribute} style="position: absolute; right: 0; top: 0; width: 200px; height: 200px; background: rgb(255, 0, 0)"></div>
        </div>
        <div style="position: absolute; left: 900px; top: 0; width: 2px; height: 900px; background: black"></div>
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
      // The widget is recognizable, without its chrome (top right of it).
      const [red, , blue] = pixel(100, 90);
      expect(blue).toBeGreaterThan(200);
      expect(red).toBeLessThan(60);
      const [chromeRed, , chromeBlue] = pixel(200, 40);
      expect(chromeBlue).toBeGreaterThan(chromeRed);
      // A 2px line, a fine detail, is no longer drawn as such.
      expect(Math.min(...pixel(360, 200))).toBeGreaterThan(100);
      // Nothing of the widget below the first screen.
      const [, green] = pixel(240, 350);
      expect(green).toBeGreaterThan(200);
      expect(pixel(240, 350)[0]).toBeGreaterThan(200);
    });
  });
});
