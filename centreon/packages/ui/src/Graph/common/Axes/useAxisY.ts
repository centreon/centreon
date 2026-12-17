import { useTheme } from '@mui/material';

import { getTicks } from '@visx/scale';
import type { Axis } from '@visx/visx';
import type { ScaleLinear } from 'd3-scale';
import { aperture, clamp, equals, isNil } from 'ramda';
import { useMemo } from 'react';

import {
  formatMetricValueWithUnit,
  getBase1024,
  getSignificantDecimalPlaces,
  getUnits
} from '../timeSeries';
import { commonTickLabelProps } from '../utils';
import type { Data, LabelProps } from './models';

interface AxisYData {
  displayUnit: boolean;
  numTicks?: number;
  tickFormat: (value: unknown) => string;
  tickLabelProps: Axis.TickLabelProps<unknown>;
  unit: string;
}

interface AxisRightData extends AxisYData {
  display: boolean;
}

interface AxisY {
  axisLeft: AxisYData;
  axisRight: AxisRightData;
}

interface Props {
  data: Omit<Data, 'timeSeries'>;
  graphHeight?: number;
  graphWidth?: number;
  isHorizontal: boolean;
  leftScale?: ScaleLinear<number, number>;
  rightScale?: ScaleLinear<number, number>;
}

const maxTickDecimalPlaces = 3;

// The ticks are abbreviated (2k, 1.5 KiB) except for percentages.
const getAbbreviationFactor = ({
  base,
  unit,
  value
}: {
  base: number;
  unit: string;
  value: number;
}): number => {
  if (equals(unit, '%')) {
    return 1;
  }

  const isBase1024 = getBase1024({ base, unit });
  const abbreviationBase = isBase1024 ? 1024 : 1000;
  const exponent = Math.floor(
    Math.log(Math.abs(value)) / Math.log(abbreviationBase)
  );

  return abbreviationBase ** clamp(0, isBase1024 ? 8 : 4, exponent);
};

// The decimals that tell two ticks of the axis apart, shared by all its ticks
// and counted in the magnitude of its largest tick.
const getTickDecimalPlaces = ({
  base,
  numTicks,
  scale,
  unit
}: {
  base: number;
  numTicks?: number;
  scale?: ScaleLinear<number, number>;
  unit: string;
}): number | null => {
  if (isNil(scale)) {
    return null;
  }

  const ticks = getTicks(scale, numTicks) as Array<number>;

  if (ticks.length < 2) {
    return null;
  }

  const step = Math.min(...aperture(2, ticks).map(([a, b]) => Math.abs(b - a)));
  const largestTick = Math.max(...ticks.map(Math.abs));
  const abbreviatedStep =
    step / getAbbreviationFactor({ base, unit, value: largestTick });

  return clamp(
    0,
    maxTickDecimalPlaces,
    // The epsilon absorbs floating point errors (0.1 - 0.09 = 0.0099…).
    -Math.floor(Math.log10(abbreviatedStep) + 1e-9)
  );
};

const useAxisY = ({
  data,
  graphHeight,
  graphWidth,
  isHorizontal,
  leftScale,
  rightScale
}: Props): AxisY => {
  const theme = useTheme();

  const { lines } = data;
  const [firstUnit, secondUnit] = getUnits(lines);

  const numTicks = isHorizontal
    ? graphHeight && Math.ceil(graphHeight / 30)
    : graphWidth && Math.ceil(graphWidth / 60);

  const displayAxisRight = data?.axisYRight?.display || Boolean(secondUnit);
  const displayUnitAxisRight =
    data?.axisYRight?.displayUnit || Boolean(secondUnit);
  const displayUnitAxisLeft = data?.axisYLeft?.displayUnit || true;
  const leftUnit = useMemo(
    () => data.axisYLeft?.unit ?? firstUnit,
    [data.axisYLeft?.unit, firstUnit]
  );
  const rightUnit = useMemo(
    () => data.axisYRight?.unit ?? secondUnit,
    [data.axisYRight?.unit, secondUnit]
  );

  const formatTick = ({
    scale,
    unit
  }: {
    scale?: ScaleLinear<number, number>;
    unit: string;
  }): ((value: unknown) => string) => {
    const tickDecimalPlaces = getTickDecimalPlaces({
      base: data.baseAxis,
      numTicks,
      scale,
      unit
    });

    return (value: unknown): string => {
      if (isNil(value)) {
        return '';
      }

      const formattedValue = formatMetricValueWithUnit({
        base: data.baseAxis,
        decimalPlaces:
          tickDecimalPlaces ?? getSignificantDecimalPlaces(value as number),
        unit,
        value: value as number
      }) as string;

      // When the legend shows the unit, drop a bare unit from the ticks, keep
      // a prefixed one (1.5 KiB) so the magnitude stays readable.
      const unitSuffix = equals(unit, '%') ? unit : ` ${unit}`;

      return data.isLegendDisplayed &&
        unit &&
        formattedValue.endsWith(unitSuffix)
        ? formattedValue.slice(0, -unitSuffix.length)
        : formattedValue;
    };
  };

  const labelProps = ({
    textAnchor,
    ...rest
  }: LabelProps): Record<string, unknown> => ({
    ...commonTickLabelProps,
    textAnchor,
    ...rest
  });

  const tickLabelPropsAxisLeft = (): Record<string, unknown> =>
    labelProps({
      dx: theme.spacing(-1),
      dy: theme.spacing(0.5),
      textAnchor: 'end'
    });

  const tickLabelPropsAxisRight = (): Record<string, unknown> =>
    labelProps({
      dx: theme.spacing(0.5),
      dy: theme.spacing(0.5),
      textAnchor: 'start'
    });

  return {
    axisLeft: {
      displayUnit: displayUnitAxisLeft,
      numTicks,
      tickFormat: formatTick({ scale: leftScale, unit: leftUnit }),
      tickLabelProps: tickLabelPropsAxisLeft,
      unit: leftUnit
    },
    axisRight: {
      display: displayAxisRight,
      displayUnit: displayUnitAxisRight,
      numTicks,
      tickFormat: formatTick({ scale: rightScale, unit: rightUnit }),
      tickLabelProps: tickLabelPropsAxisRight,
      unit: rightUnit
    }
  };
};

export default useAxisY;
