import type { PropsWithChildren, ReactElement } from 'react';

import type { Equipment, Reading } from '../models';
import { conditionColors, getLevelColor, hardware } from './palette';

export interface DrawingProps {
  equipment: Equipment;
}

// An equipment that is down shows a dark screen and sends nothing.
export const isSilent = ({ host }: Equipment): boolean =>
  host.status === 'critical' || host.status === 'unknown';

export const Scene = ({
  children,
  hasFloor = false
}: PropsWithChildren<{ hasFloor?: boolean }>): ReactElement => (
  <svg aria-hidden className="block h-auto w-full" viewBox="0 0 240 150">
    {hasFloor && (
      <path
        className="stroke-text-secondary"
        d="M14 142 H226"
        opacity={0.4}
        strokeLinecap="round"
        strokeWidth={2}
      />
    )}
    {children}
  </svg>
);

interface LightProps extends DrawingProps {
  radius?: number;
  x: number;
  y: number;
}

export const StateLight = ({
  equipment,
  radius = 4,
  x,
  y
}: LightProps): ReactElement => (
  <circle
    cx={x}
    cy={y}
    data-testid="state-light"
    fill={conditionColors[equipment.condition]}
    r={radius}
  />
);

export const Power = ({
  equipment,
  x,
  y
}: DrawingProps & { x: number; y: number }): ReactElement => (
  <g
    data-testid="power"
    fill="none"
    stroke={conditionColors[equipment.condition]}
    strokeLinecap="round"
    strokeWidth={4}
  >
    <path d={`M${x - 8} ${y - 6} a11 11 0 1 0 16 0`} />
    <path d={`M${x} ${y - 12} V${y}`} />
  </g>
);

const characterWidth = 0.56;

export const truncate = (text: string, width: number, size: number): string => {
  const maxLength = Math.max(Math.floor(width / (size * characterWidth)), 2);

  return text.length > maxLength ? `${text.slice(0, maxLength - 1)}…` : text;
};

interface TextProps {
  anchor?: 'start' | 'middle' | 'end';
  color?: string;
  isBold?: boolean;
  maxWidth?: number;
  size?: number;
  text: string;
  x: number;
  y: number;
}

export const Text = ({
  anchor = 'start',
  color = hardware.text,
  isBold = false,
  maxWidth = 240,
  size = 12,
  text,
  x,
  y
}: TextProps): ReactElement => (
  <text
    fill={color}
    fontSize={size}
    fontWeight={isBold ? 700 : 500}
    textAnchor={anchor}
    x={x}
    y={y}
  >
    {truncate(text, maxWidth, size)}
  </text>
);

interface ReadingRowsProps {
  readings: Array<Reading>;
  step: number;
  width: number;
  x: number;
  y: number;
}

const rowSize = 11;

// The name of what is measured, its value, and a bar when it is a share.
export const ReadingRows = ({
  readings,
  step,
  width,
  x,
  y
}: ReadingRowsProps): ReactElement => (
  <g>
    {readings.map(({ condition, label, source, text, usage }, index) => {
      const rowY = y + index * step;
      const valueWidth = text.length * rowSize * characterWidth + 6;

      return (
        <g
          data-condition={condition}
          data-testid="reading"
          key={source + label}
        >
          <Text
            color={hardware.label}
            maxWidth={width - valueWidth}
            size={rowSize}
            text={label}
            x={x}
            y={rowY + rowSize}
          />
          <Text
            anchor="end"
            color={
              condition === 'ok' ? hardware.text : conditionColors[condition]
            }
            isBold
            size={rowSize}
            text={text}
            x={x + width}
            y={rowY + rowSize}
          />
          {usage !== undefined && (
            <LevelBar
              color={getLevelColor(condition)}
              usage={usage}
              width={width}
              x={x}
              y={rowY + rowSize + 4}
            />
          )}
        </g>
      );
    })}
  </g>
);

interface LevelBarProps {
  color: string;
  usage: number;
  width: number;
  x: number;
  y: number;
}

export const LevelBar = ({
  color,
  usage,
  width,
  x,
  y
}: LevelBarProps): ReactElement => (
  <g>
    <rect fill={hardware.empty} height={4} rx={2} width={width} x={x} y={y} />
    <rect
      fill={color}
      height={4}
      rx={2}
      width={(width * usage) / 100}
      x={x}
      y={y}
    />
  </g>
);

interface LevelColumnProps {
  color: string;
  height: number;
  usage: number;
  width: number;
  x: number;
  y: number;
}

export const LevelColumn = ({
  color,
  height,
  usage,
  width,
  x,
  y
}: LevelColumnProps): ReactElement => (
  <g data-testid="level">
    <rect
      fill={hardware.empty}
      height={height}
      rx={2}
      width={width}
      x={x}
      y={y}
    />
    <rect
      fill={color}
      height={(height * usage) / 100}
      rx={2}
      width={width}
      x={x}
      y={y + height * (1 - usage / 100)}
    />
  </g>
);

export const Wheel = ({
  radius = 13,
  x,
  y
}: {
  radius?: number;
  x: number;
  y: number;
}): ReactElement => (
  <g>
    <circle cx={x} cy={y} fill={hardware.recess} r={radius} />
    <circle cx={x} cy={y} fill={hardware.label} r={radius * 0.5} />
    <circle cx={x} cy={y} fill={hardware.recess} r={radius * 0.18} />
  </g>
);

export const range = (count: number): Array<number> =>
  Array.from({ length: count }, (_, index) => index);

interface PlateProps {
  height?: number;
  reading?: Reading;
  size?: number;
  width: number;
  x: number;
  y: number;
}

// A value alone, on a dark plate. No value, no plate.
export const Plate = ({
  height = 24,
  reading,
  size = 14,
  width,
  x,
  y
}: PlateProps): ReactElement | null =>
  reading ? (
    <g data-testid="plate">
      <rect
        fill={hardware.recess}
        height={height}
        rx={4}
        width={width}
        x={x}
        y={y}
      />
      <Text
        anchor="middle"
        color={
          reading.condition === 'ok'
            ? hardware.text
            : conditionColors[reading.condition]
        }
        isBold
        maxWidth={width - 6}
        size={size}
        text={reading.text}
        x={x + width / 2}
        y={y + height / 2 + size * 0.35}
      />
    </g>
  ) : null;

interface ReadingsScreenProps extends DrawingProps {
  height: number;
  readings: Array<Reading>;
  step?: number;
  width: number;
  x: number;
  y: number;
}

// What is measured, line by line, or only the power light when nothing is.
export const ReadingsScreen = ({
  equipment,
  height,
  readings,
  step = 28,
  width,
  x,
  y
}: ReadingsScreenProps): ReactElement => (
  <g>
    <rect
      fill={hardware.recess}
      height={height}
      rx={4}
      width={width}
      x={x}
      y={y}
    />
    {isSilent(equipment) || readings.length === 0 ? (
      <Power equipment={equipment} x={x + width / 2} y={y + height / 2 + 2} />
    ) : (
      <ReadingRows
        readings={readings}
        step={step}
        width={width - 16}
        x={x + 8}
        y={y + 7}
      />
    )}
  </g>
);
