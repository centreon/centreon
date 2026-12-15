import { ThemeMode } from '@centreon/ui-context';

import { fallbackThumbnails, getFallbackThumbnail } from './fallbackThumbnail';

const { light } = ThemeMode;

describe('getFallbackThumbnail', () => {
  it('gives each of consecutive dashboards a different image', () => {
    const images = fallbackThumbnails.map((_, index) =>
      getFallbackThumbnail({ id: index + 1, themeMode: light })
    );

    expect(new Set(images).size).toBe(fallbackThumbnails.length);
  });

  it('cycles through the images past the last one', () => {
    expect(
      getFallbackThumbnail({
        id: fallbackThumbnails.length + 1,
        themeMode: light
      })
    ).toBe(getFallbackThumbnail({ id: 1, themeMode: light }));
  });

  it('gives the light and dark versions of the same image', () => {
    const lightImage = getFallbackThumbnail({ id: 3, themeMode: light });
    const darkImage = getFallbackThumbnail({
      id: 3,
      themeMode: ThemeMode.dark
    });

    expect(
      fallbackThumbnails.some(
        (image) => image.light === lightImage && image.dark === darkImage
      )
    ).toBe(true);
    expect(lightImage).not.toBe(darkImage);
  });

  it('defaults to the dark version without a theme mode', () => {
    expect(getFallbackThumbnail({ id: 3 })).toBe(
      getFallbackThumbnail({ id: 3, themeMode: ThemeMode.dark })
    );
  });
});
