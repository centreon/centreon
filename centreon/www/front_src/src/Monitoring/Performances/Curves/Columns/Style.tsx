import {
  FormatColorFillOutlined as FilledIcon,
  SwapVertOutlined as InvertedIcon,
  LayersOutlined as StackedIcon
} from '@mui/icons-material';
import { Tooltip } from '@mui/material';

import type { ComponentColumnProps } from '@centreon/ui';

import type { ComponentType, ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { Curve } from '../models';
import {
  labelFilled,
  labelInverted,
  labelRandomColor,
  labelStacked,
  labelStackedAt
} from '../translatedLabels';
import { getAreaOpacity, isHexColor, randomColorStops } from '../utils';

const randomBackground = `linear-gradient(to right, ${randomColorStops.join(', ')})`;

const Indicator = ({
  Icon,
  label
}: {
  Icon: ComponentType<{ className?: string }>;
  label: string;
}): ReactElement => (
  <Tooltip title={label}>
    <span aria-label={label} className="flex" role="img">
      <Icon className="size-4 text-text-secondary" />
    </span>
  </Tooltip>
);

// A swatch of the line over its area, and what else changes how it is drawn.
const Style = ({ row }: ComponentColumnProps): ReactElement => {
  const { t } = useTranslation();
  const {
    areaColor,
    colorMode,
    isFilled,
    isInverted,
    isStacked,
    lineColor,
    order,
    transparency
  } = row as unknown as Curve;

  const isRandom = colorMode === 'random' || !isHexColor(lineColor);
  const lineBackground = isRandom ? randomBackground : (lineColor as string);
  const areaBackground = isHexColor(areaColor) ? areaColor : lineBackground;

  return (
    <div className="flex items-center gap-2">
      <Tooltip title={isRandom ? t(labelRandomColor) : (lineColor as string)}>
        <span
          aria-label={isRandom ? t(labelRandomColor) : (lineColor as string)}
          className="relative inline-block h-4 w-7 shrink-0 overflow-hidden rounded-sm border border-divider bg-background-paper"
          data-testid={`curve-swatch_${row.id}`}
          role="img"
        >
          {isFilled && (
            <span
              className="absolute inset-x-0 top-1/2 bottom-0"
              style={{
                background: areaBackground,
                opacity: getAreaOpacity(transparency)
              }}
            />
          )}
          <span
            className="absolute inset-x-0 top-1/2 h-0.5 -translate-y-1/2"
            style={{ background: lineBackground }}
          />
        </span>
      </Tooltip>
      {isFilled && <Indicator Icon={FilledIcon} label={t(labelFilled)} />}
      {isStacked && (
        <Indicator
          Icon={StackedIcon}
          label={
            order === null ? t(labelStacked) : t(labelStackedAt, { order })
          }
        />
      )}
      {isInverted && <Indicator Icon={InvertedIcon} label={t(labelInverted)} />}
    </div>
  );
};

export default Style;
