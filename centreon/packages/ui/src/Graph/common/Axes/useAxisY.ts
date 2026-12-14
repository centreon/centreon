import { useTheme } from '@mui/material';

import type { Axis } from '@visx/visx';
import { equals, isNil } from 'ramda';
import { useMemo } from 'react';

import { formatMetricValueWithUnit, getUnits } from '../timeSeries';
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
}

// One decimal, more below 1 so that the ticks of a small range differ.
const getDecimalPlaces = (value: number): number => {
  const absoluteValue = Math.abs(value);

  if (equals(absoluteValue, 0) || absoluteValue >= 1) {
    return 1;
  }

  return Math.min(4, Math.ceil(-Math.log10(absoluteValue)) + 1);
};

const useAxisY = ({
  data,
  graphHeight,
  graphWidth,
  isHorizontal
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

  const formatTick =
    ({ unit }: { unit: string }) =>
    (value: unknown): string => {
      if (isNil(value)) {
        return '';
      }

      const formattedValue = formatMetricValueWithUnit({
        base: data.baseAxis,
        decimalPlaces: getDecimalPlaces(value as number),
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
      tickFormat: formatTick({
        unit: leftUnit
      }),
      tickLabelProps: tickLabelPropsAxisLeft,
      unit: leftUnit
    },
    axisRight: {
      display: displayAxisRight,
      displayUnit: displayUnitAxisRight,
      numTicks,
      tickFormat: formatTick({ unit: rightUnit }),
      tickLabelProps: tickLabelPropsAxisRight,
      unit: rightUnit
    }
  };
};

export default useAxisY;
