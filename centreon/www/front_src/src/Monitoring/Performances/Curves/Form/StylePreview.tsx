import { Typography } from '@mui/material';

import type { InputPropsWithoutGroup } from '@centreon/ui';

import { type FormikValues, useFormikContext } from 'formik';
import { type ReactElement, useId } from 'react';
import { useTranslation } from 'react-i18next';

import { labelPreview } from '../translatedLabels';
import { getAreaOpacity, isHexColor, randomColorStops } from '../utils';
import { defaultTransparency } from './defaultValues';

const width = 240;
const height = 72;
const padding = 8;

// A made-up series, enough to show the line and the area under it.
const series = [0.3, 0.5, 0.42, 0.68, 0.55, 0.82, 0.6, 0.74, 0.48, 0.62];

const getPoints = (isInverted: boolean): Array<[number, number]> =>
  series.map((value, index) => {
    const x = padding + (index * (width - 2 * padding)) / (series.length - 1);
    const offset = value * (height - 2 * padding);

    return [x, isInverted ? padding + offset : height - padding - offset];
  });

const toPath = (points: Array<[number, number]>): string =>
  points
    .map(([x, y], index) => `${index === 0 ? 'M' : 'L'}${x},${y}`)
    .join(' ');

// The curve as a graph draws it, from what the form holds: colours, filling
// and its transparency, and the side of the axis.
const StylePreview = ({ label }: InputPropsWithoutGroup): ReactElement => {
  const { t } = useTranslation();
  // Usable in `url(#…)`, which a colon would break.
  const gradientId = `curve-preview-${useId().replace(/[^\w-]/g, '')}`;

  const { values } = useFormikContext<FormikValues>();

  const isRandom = values.colorMode === 'random';
  const isInverted = !!values.isInverted;
  const transparency =
    typeof values.transparency === 'number'
      ? values.transparency
      : defaultTransparency;

  const lineColor = isRandom
    ? `url(#${gradientId})`
    : isHexColor(values.lineColor)
      ? values.lineColor
      : 'currentColor';
  const areaColor = isHexColor(values.areaColor) ? values.areaColor : lineColor;

  const points = getPoints(isInverted);
  const axis = isInverted ? padding : height - padding;
  const line = toPath(points);
  const area = `${line} L${width - padding},${axis} L${padding},${axis} Z`;

  return (
    <figure className="m-0 flex flex-col gap-1">
      <Typography component="figcaption" variant="subtitle2">
        {t(label || labelPreview)}
      </Typography>
      <svg
        aria-label={t(labelPreview)}
        className="w-full max-w-120 rounded-sm border border-divider bg-background-paper text-text-secondary"
        data-testid="curve-style-preview"
        role="img"
        viewBox={`0 0 ${width} ${height}`}
      >
        <defs>
          <linearGradient id={gradientId} x1="0" x2="1" y1="0" y2="0">
            {randomColorStops.map((color, index) => (
              <stop
                key={color}
                offset={index / (randomColorStops.length - 1)}
                stopColor={color}
              />
            ))}
          </linearGradient>
        </defs>
        <line
          className="stroke-divider"
          x1={padding}
          x2={width - padding}
          y1={axis}
          y2={axis}
        />
        {values.isFilled && (
          <path
            d={area}
            data-testid="curve-style-preview-area"
            fill={areaColor}
            fillOpacity={getAreaOpacity(transparency)}
          />
        )}
        <path
          d={line}
          data-testid="curve-style-preview-line"
          fill="none"
          stroke={lineColor}
          strokeLinejoin="round"
          strokeWidth={2}
        />
      </svg>
    </figure>
  );
};

export default StylePreview;
