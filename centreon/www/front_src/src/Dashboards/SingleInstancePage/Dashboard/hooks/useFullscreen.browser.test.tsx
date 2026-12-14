import { rs } from '@rstest/core';
import { act, renderHook } from '@testing-library/react';

import { useFullscreen } from './useFullscreen';

let page: HTMLDivElement;
let fullscreenElement: Element | null = null;

const changeFullscreenElement = (element: Element | null): void => {
  fullscreenElement = element;
  act(() => {
    document.dispatchEvent(new Event('fullscreenchange'));
  });
};

describe('useFullscreen', () => {
  beforeEach(() => {
    expect.hasAssertions();

    page = document.createElement('div');
    page.id = 'page';
    document.body.appendChild(page);

    fullscreenElement = null;
    Object.defineProperty(document, 'fullscreenElement', {
      configurable: true,
      get: () => fullscreenElement
    });
  });

  afterEach(() => {
    page.remove();
    // Back to the browser's own property.
    delete (document as { fullscreenElement?: Element | null })
      .fullscreenElement;
  });

  it('puts the page in fullscreen when it is not', () => {
    const requestFullscreen = rs.fn(() => Promise.resolve());
    page.requestFullscreen = requestFullscreen;
    const { result } = renderHook(() => useFullscreen('page'));

    expect(result.current.isFullscreen).toBe(false);

    result.current.toggleFullscreen();

    expect(requestFullscreen).toHaveBeenCalled();
  });

  it('leaves fullscreen when the page is in fullscreen', () => {
    const exitFullscreen = rs
      .spyOn(document, 'exitFullscreen')
      .mockImplementation(() => Promise.resolve());
    const { result } = renderHook(() => useFullscreen('page'));

    changeFullscreenElement(page);
    result.current.toggleFullscreen();

    expect(exitFullscreen).toHaveBeenCalled();
  });

  it('follows the fullscreen state of the browser', () => {
    const { result } = renderHook(() => useFullscreen('page'));

    changeFullscreenElement(page);

    expect(result.current.isFullscreen).toBe(true);

    changeFullscreenElement(null);

    expect(result.current.isFullscreen).toBe(false);
  });
});
