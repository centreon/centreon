import { ThemeMode } from '@centreon/ui-context';

import { equals } from 'ramda';

import chartDark from '../../../../assets/dashboardThumbnailFallbacks/chart-dark.svg';
import chartLight from '../../../../assets/dashboardThumbnailFallbacks/chart-light.svg';
import gaugeDark from '../../../../assets/dashboardThumbnailFallbacks/gauge-dark.svg';
import gaugeLight from '../../../../assets/dashboardThumbnailFallbacks/gauge-light.svg';
import mosaicDark from '../../../../assets/dashboardThumbnailFallbacks/mosaic-dark.svg';
import mosaicLight from '../../../../assets/dashboardThumbnailFallbacks/mosaic-light.svg';
import statusGridDark from '../../../../assets/dashboardThumbnailFallbacks/statusgrid-dark.svg';
import statusGridLight from '../../../../assets/dashboardThumbnailFallbacks/statusgrid-light.svg';
import tableDark from '../../../../assets/dashboardThumbnailFallbacks/table-dark.svg';
import tableLight from '../../../../assets/dashboardThumbnailFallbacks/table-light.svg';
import tilesDark from '../../../../assets/dashboardThumbnailFallbacks/tiles-dark.svg';
import tilesLight from '../../../../assets/dashboardThumbnailFallbacks/tiles-light.svg';

export const fallbackThumbnails: Array<{ dark: string; light: string }> = [
  { dark: chartDark, light: chartLight },
  { dark: tilesDark, light: tilesLight },
  { dark: statusGridDark, light: statusGridLight },
  { dark: tableDark, light: tableLight },
  { dark: gaugeDark, light: gaugeLight },
  { dark: mosaicDark, light: mosaicLight }
];

interface Props {
  id: number;
  themeMode?: ThemeMode;
}

// Stable per dashboard id; consecutive ids get different images.
export const getFallbackThumbnail = ({ id, themeMode }: Props): string => {
  const { dark, light } =
    fallbackThumbnails[Math.abs(id) % fallbackThumbnails.length];

  return equals(themeMode, ThemeMode.light) ? light : dark;
};
