import {
  captureDashboardThumbnail,
  getThumbnailArea,
  isNodeInThumbnail,
  thumbnailExcludeAttribute
} from './dashboardThumbnail';

const container = { height: 800, width: 1200 };

const element = (html: string): Element => {
  const wrapper = document.createElement('div');
  wrapper.innerHTML = html;

  return wrapper.firstElementChild as Element;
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
    it('captures the top of the grid, at most in the card ratio, when there is no widget', () => {
      expect(getThumbnailArea({ container, items: [] })).toEqual({
        height: 800,
        left: 0,
        top: 0,
        width: 1200
      });
      expect(
        getThumbnailArea({ container: { height: 300, width: 1200 }, items: [] })
      ).toEqual({ height: 300, left: 0, top: 0, width: 1200 });
    });

    it('fits the placed widgets with a margin, lengthened downwards when too wide', () => {
      expect(
        getThumbnailArea({
          container,
          items: [
            { height: 200, left: 8, top: 8, width: 584 },
            { height: 200, left: 608, top: 8, width: 584 }
          ]
        })
      ).toEqual({ height: 900, left: 0, top: 0, width: 1200 });
    });

    it('widens the area on both sides within the grid when it is too tall', () => {
      expect(
        getThumbnailArea({
          container,
          items: [{ height: 584, left: 408, top: 108, width: 184 }]
        })
      ).toEqual({ height: 600, left: 100, top: 100, width: 800 });
    });

    it('keeps the widened area within the grid', () => {
      expect(
        getThumbnailArea({
          container,
          items: [{ height: 584, left: 8, top: 8, width: 184 }]
        })
      ).toEqual({ height: 600, left: 0, top: 0, width: 800 });
    });
  });

  describe('captureDashboardThumbnail', () => {
    it('captures the placed widgets only, without their chrome', async () => {
      const grid = document.createElement('div');
      grid.className = 'react-grid-layout';
      grid.style.cssText =
        'position: relative; width: 1200px; height: 800px; background: white';
      grid.innerHTML = `
        <div class="react-grid-item" style="position: absolute; left: 408px; top: 108px; width: 184px; height: 584px; background: rgb(0, 0, 255)">
          <div ${thumbnailExcludeAttribute} style="position: absolute; right: 0; top: 0; width: 40px; height: 40px; background: rgb(255, 0, 0)"></div>
        </div>`;
      document.body.appendChild(grid);

      const blob = await captureDashboardThumbnail({
        backgroundColor: 'white',
        grid
      });
      grid.remove();

      const image = await createImageBitmap(blob as Blob);
      const canvas = document.createElement('canvas');
      canvas.width = image.width;
      canvas.height = image.height;
      const context = canvas.getContext('2d') as CanvasRenderingContext2D;
      context.drawImage(image, 0, 0);

      const scale = image.width / 800;
      const pixel = (x: number, y: number): Array<number> =>
        Array.from(
          context.getImageData(
            Math.round(x * scale),
            Math.round(y * scale),
            1,
            1
          ).data
        ).slice(0, 3);

      // The 800×600 area around the widget, at the card ratio.
      expect(image.width / image.height).toBeCloseTo(4 / 3, 2);
      // The widget, then the place of its chrome, drawn as the widget.
      expect(pixel(400, 300)).toEqual([0, 0, 255]);
      expect(pixel(480, 30)).toEqual([0, 0, 255]);
      // The background around it.
      expect(pixel(100, 300)).toEqual([255, 255, 255]);
    });
  });
});
