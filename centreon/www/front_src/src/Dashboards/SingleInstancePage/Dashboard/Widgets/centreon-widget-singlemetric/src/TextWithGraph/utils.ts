import { scaleLinear } from '@visx/scale';
import { isEmpty } from 'ramda';

// Below this size, the minimum and maximum of the graph are not written: the
// value keeps the room.
export const minWidthForBoundaries = 120;
export const minHeightForBoundaries = 96;

// The value is as large as the tile allows, within these bounds.
const minValueFontSize = 12;
const maxValueFontSize = 80;
// The share of the tile width the value may take, and of the tile height.
const valueWidthRatio = 0.8;
const valueHeightRatio = 0.4;
// The average width of a bold digit, relative to the font size.
const characterWidthRatio = 0.6;

// The rough number of steps the bounds of the domain are rounded to.
const domainRoundingSteps = 5;

// An area is read from its baseline: the domain always includes zero, and is
// rounded to readable bounds.
export const getValueDomain = (values: Array<number>): [number, number] => {
  if (isEmpty(values)) {
    return [0, 1];
  }

  const lowest = Math.min(0, ...values);
  const highest = Math.max(0, ...values);

  if (lowest === highest) {
    return [0, 1];
  }

  const [niceLowest, niceHighest] = scaleLinear<number>({
    domain: [lowest, highest],
    nice: domainRoundingSteps
  }).domain();

  return [niceLowest, niceHighest];
};

interface GetValueFontSizeProps {
  height: number;
  text: string;
  width: number;
}

// The font size that lets the value fill the tile without overflowing it.
export const getValueFontSize = ({
  height,
  text,
  width
}: GetValueFontSizeProps): number => {
  const fittingWidth =
    (width * valueWidthRatio) /
    (Math.max(text.length, 1) * characterWidthRatio);
  const fittingHeight = height * valueHeightRatio;

  return Math.round(
    Math.min(
      maxValueFontSize,
      Math.max(minValueFontSize, Math.min(fittingWidth, fittingHeight))
    )
  );
};

interface CanDisplayBoundariesProps {
  height: number;
  width: number;
}

export const canDisplayBoundaries = ({
  height,
  width
}: CanDisplayBoundariesProps): boolean =>
  width >= minWidthForBoundaries && height >= minHeightForBoundaries;
