import { fallbackThumbnails, getFallbackThumbnail } from './fallbackThumbnail';

describe('getFallbackThumbnail', () => {
  it('gives the same image to a dashboard on every call', () => {
    expect(getFallbackThumbnail({ id: 7, themeMode: 'light' })).toBe(
      getFallbackThumbnail({ id: 7, themeMode: 'light' })
    );
  });

  it('gives each of consecutive dashboards a different image', () => {
    const ids = fallbackThumbnails.map((_, index) => index + 1);
    const images = ids.map((id) =>
      getFallbackThumbnail({ id, themeMode: 'light' })
    );

    expect(new Set(images).size).toBe(fallbackThumbnails.length);
  });

  it('follows the theme mode', () => {
    const { dark, light } = fallbackThumbnails[3];

    expect(getFallbackThumbnail({ id: 3, themeMode: 'light' })).toBe(light);
    expect(getFallbackThumbnail({ id: 3, themeMode: 'dark' })).toBe(dark);
    expect(light).not.toBe(dark);
  });
});
