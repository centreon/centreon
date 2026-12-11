import { renderHook } from '@testing-library/react-hooks';

import usePlotInsets from './usePlotInsets';

const box = (left: number, right: number): DOMRect =>
  ({ left, right }) as DOMRect;

// a chart container 1000px wide whose time axis runs from 60px to 940px
const drawChart = (): HTMLElement => {
  const container = document.createElement('div');
  container.innerHTML =
    '<svg><g class="visx-axis-bottom"><line class="visx-axis-line"></line></g></svg>';
  container.getBoundingClientRect = () => box(100, 1100);
  const axisLine = container.querySelector('.visx-axis-line') as Element;
  axisLine.getBoundingClientRect = () => box(160, 1040);

  return container;
};

describe('usePlotInsets', () => {
  beforeAll(() => {
    // jsdom has neither: the measure is taken once, on the next frame
    global.ResizeObserver = class {
      observe = (): void => undefined;
      disconnect = (): void => undefined;
    } as unknown as typeof ResizeObserver;
    jest
      .spyOn(window, 'requestAnimationFrame')
      .mockImplementation((callback) => {
        callback(0);

        return 0;
      });
  });

  it('measures the plot area of a chart drawn after the first render', () => {
    const { result, rerender } = renderHook(
      ({ element }) => usePlotInsets(element),
      { initialProps: { element: null as HTMLElement | null } }
    );

    expect(result.current).toEqual({ left: 0, right: 0 });

    rerender({ element: drawChart() });

    expect(result.current).toEqual({ left: 60, right: 60 });
  });
});
