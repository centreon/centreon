import type { ReactElement } from 'react';

import { findReading, findReadings, getMainReadings } from '../readings';
import Gauge from './Gauge';
import { getLevelColor, glass, hardware, paper } from './palette';
import {
  type DrawingProps,
  isSilent,
  LevelColumn,
  Power,
  ReadingRows,
  range,
  Scene,
  StateLight,
  Text,
  truncate
} from './Scene';

interface ScreenProps extends DrawingProps {
  height: number;
  width: number;
  x: number;
  y: number;
}

// The processor and the memory, or what the services measure without them.
const Screen = ({
  equipment,
  height,
  width,
  x,
  y
}: ScreenProps): ReactElement => {
  const { cpu, memory } = equipment.parts;
  const battery =
    equipment.type === 'laptop' ? findReading(equipment, 'battery') : undefined;
  const readings = battery ? [battery] : [];
  const hasGauges = cpu?.usage !== undefined || memory?.usage !== undefined;
  const others = getMainReadings(equipment, 2);
  const inner = { width: width - 20, x: x + 10 };

  return (
    <g>
      <rect
        fill={hardware.recess}
        height={height}
        rx={3}
        width={width}
        x={x}
        y={y}
      />
      {isSilent(equipment) ||
      (!hasGauges && !battery && others.length === 0) ? (
        <Power equipment={equipment} x={x + width / 2} y={y + height / 2 + 2} />
      ) : (
        <>
          {hasGauges && (
            <>
              <Gauge label="CPU" part={cpu} {...inner} y={y + 7} />
              {!battery && (
                <Gauge label="MEM" part={memory} {...inner} y={y + 33} />
              )}
            </>
          )}
          <ReadingRows
            readings={hasGauges || battery ? readings : others}
            step={26}
            {...inner}
            y={y + (hasGauges ? 34 : 7)}
          />
        </>
      )}
    </g>
  );
};

export const Desktop = ({ equipment }: DrawingProps): ReactElement => (
  <Scene hasFloor>
    <rect
      fill={hardware.body}
      height={112}
      rx={5}
      stroke={hardware.edge}
      width={42}
      x={24}
      y={29}
    />
    {[38, 48].map((y) => (
      <rect
        fill={hardware.recess}
        height={5}
        key={y}
        rx={2}
        width={26}
        x={32}
        y={y}
      />
    ))}
    <StateLight equipment={equipment} x={45} y={68} />
    {range(5).map((index) => (
      <rect
        fill={hardware.recess}
        height={3}
        key={index}
        rx={1}
        width={24}
        x={33}
        y={98 + index * 7}
      />
    ))}
    <path d="M136 112 H160 L164 137 H132 Z" fill={hardware.empty} />
    <rect fill={hardware.empty} height={6} rx={3} width={60} x={118} y={135} />
    <rect fill={hardware.body} height={90} rx={6} width={136} x={80} y={24} />
    <Screen equipment={equipment} height={76} width={122} x={87} y={31} />
  </Scene>
);

export const Laptop = ({ equipment }: DrawingProps): ReactElement => (
  <Scene hasFloor>
    <rect fill={hardware.body} height={96} rx={7} width={144} x={48} y={22} />
    <Screen equipment={equipment} height={80} width={128} x={56} y={30} />
    <path
      d="M32 121 H208 L214 135 Q214 140 208 140 H32 Q26 140 26 135 Z"
      fill={hardware.empty}
    />
    <rect fill={hardware.body} height={5} rx={2} width={36} x={102} y={121} />
    <StateLight equipment={equipment} radius={3} x={198} y={131} />
  </Scene>
);

const inks: Array<[RegExp, string]> = [
  [/cyan/i, '#00a0c8'],
  [/magenta/i, '#d6408f'],
  [/yellow|jaune/i, '#f2c200']
];
const blackInk = '#8a93a8';
const maxSupplies = 6;

export const Printer = ({ equipment }: DrawingProps): ReactElement => {
  const supplies = findReadings(equipment, 'supply').slice(0, maxSupplies);
  const other = supplies.length === 0 ? getMainReadings(equipment, 1) : [];
  const width = Math.min(108 / Math.max(supplies.length, 1) - 5, 18);
  const left = 112 - (supplies.length * (width + 5)) / 2;

  return (
    <Scene hasFloor>
      <path
        d="M72 46 L78 12 H162 L168 46 Z"
        fill={paper}
        stroke={hardware.outline}
        strokeWidth={1.5}
      />
      <rect fill={hardware.body} height={66} rx={8} width={164} x={38} y={42} />
      <rect
        fill={hardware.recess}
        height={46}
        rx={4}
        width={124}
        x={48}
        y={51}
      />
      {supplies.map(({ condition, label, source, usage = 0 }, index) => (
        <LevelColumn
          color={
            condition === 'ok'
              ? (inks.find(([name]) => name.test(label))?.[1] ?? blackInk)
              : getLevelColor(condition)
          }
          height={36}
          key={source + label}
          usage={usage}
          width={width}
          x={left + index * (width + 5)}
          y={56}
        />
      ))}
      <ReadingRows readings={other} step={20} width={108} x={56} y={62} />
      <StateLight equipment={equipment} x={187} y={62} />
      <rect
        fill={hardware.recess}
        height={8}
        rx={2}
        width={132}
        x={54}
        y={102}
      />
      <path
        d="M64 106 H176 L184 137 H56 Z"
        fill={paper}
        stroke={hardware.outline}
        strokeLinejoin="round"
        strokeWidth={1.5}
      />
      <path
        d="M76 117 H152 M74 126 H164"
        opacity={0.5}
        stroke={hardware.outline}
        strokeLinecap="round"
        strokeWidth={2}
      />
    </Scene>
  );
};

export const IpPhone = ({ equipment }: DrawingProps): ReactElement => {
  const [reading] = getMainReadings(equipment, 1);
  const isOff = isSilent(equipment);

  return (
    <Scene hasFloor>
      <path
        d="M46 40 Q46 32 54 32 H186 Q194 32 194 40 L204 134 Q204 140 198 140 H42 Q36 140 36 134 Z"
        fill={hardware.body}
      />
      <rect
        fill={hardware.recess}
        height={106}
        rx={14}
        width={30}
        x={50}
        y={26}
      />
      {[32, 102].map((y) => (
        <rect
          fill={hardware.empty}
          height={24}
          key={y}
          rx={9}
          width={22}
          x={54}
          y={y}
        />
      ))}
      <rect
        fill={isOff ? hardware.recess : glass}
        height={34}
        rx={4}
        width={86}
        x={93}
        y={44}
      />
      {!isOff && reading && (
        <Text
          anchor="middle"
          color={hardware.recess}
          isBold
          maxWidth={78}
          size={15}
          text={reading.text}
          x={136}
          y={66}
        />
      )}
      <StateLight equipment={equipment} x={187} y={40} />
      {range(12).map((index) => (
        <rect
          fill={hardware.label}
          height={10}
          key={index}
          rx={2}
          width={18}
          x={93 + (index % 4) * 23}
          y={87 + Math.floor(index / 4) * 15}
        />
      ))}
    </Scene>
  );
};

export const Camera = ({ equipment }: DrawingProps): ReactElement => {
  const reading =
    findReading(equipment, 'frames') ?? getMainReadings(equipment, 1)[0];
  const text = reading && truncate(reading.text, 90, 12);

  return (
    <Scene>
      <path
        d="M44 14 V72 L82 58"
        fill="none"
        stroke={hardware.empty}
        strokeLinejoin="round"
        strokeWidth={10}
      />
      <rect fill={hardware.body} height={28} rx={4} width={20} x={34} y={8} />
      <g transform="rotate(12 130 66)">
        <rect
          fill={paper}
          height={52}
          rx={11}
          stroke={hardware.outline}
          strokeWidth={2}
          width={122}
          x={70}
          y={38}
        />
        <rect
          fill={hardware.body}
          height={42}
          rx={8}
          width={28}
          x={158}
          y={43}
        />
        <circle cx={172} cy={64} fill={hardware.recess} r={11} />
        <circle
          cx={172}
          cy={64}
          fill={isSilent(equipment) ? hardware.empty : hardware.usage}
          r={6}
        />
        <circle cx={169} cy={61} fill={hardware.text} r={2} />
        <StateLight equipment={equipment} x={86} y={52} />
      </g>
      {text && (
        <g>
          <rect
            fill={hardware.body}
            height={24}
            rx={12}
            width={110}
            x={65}
            y={119}
          />
          <Text anchor="middle" text={text} x={120} y={135} />
        </g>
      )}
    </Scene>
  );
};
