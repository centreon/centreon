import type { ReactElement } from 'react';

import { findReading, getMainReadings, pickReadings } from '../readings';
import {
  conditionColors,
  getLevelColor,
  glass,
  hardware,
  paper
} from './palette';
import {
  type DrawingProps,
  isSilent,
  LevelBar,
  Plate,
  Power,
  ReadingsScreen,
  range,
  Scene,
  StateLight,
  Text
} from './Scene';

export const Smartphone = ({ equipment }: DrawingProps): ReactElement => (
  <Scene>
    <rect
      fill={hardware.body}
      height={146}
      rx={14}
      stroke={hardware.edge}
      strokeWidth={2}
      width={104}
      x={68}
      y={2}
    />
    <rect fill={hardware.empty} height={4} rx={2} width={28} x={106} y={8} />
    <ReadingsScreen
      equipment={equipment}
      height={112}
      readings={pickReadings(equipment, ['battery'], 3)}
      step={34}
      width={92}
      x={74}
      y={17}
    />
    <StateLight equipment={equipment} radius={5} x={120} y={138} />
  </Scene>
);

export const Website = ({ equipment }: DrawingProps): ReactElement => {
  const [first, ...others] = pickReadings(equipment, ['delay'], 3);
  const isDark = isSilent(equipment) || !first;

  return (
    <Scene>
      <rect
        fill={hardware.recess}
        height={136}
        rx={8}
        stroke={hardware.outline}
        strokeWidth={2}
        width={224}
        x={8}
        y={7}
      />
      <path
        d="M9 34 V16 Q9 8 17 8 H223 Q231 8 231 16 V34 Z"
        fill={hardware.empty}
      />
      {range(3).map((index) => (
        <circle
          cx={21 + index * 11}
          cy={21}
          fill={hardware.label}
          key={index}
          r={3.5}
        />
      ))}
      <rect fill={paper} height={15} rx={7.5} width={164} x={58} y={13.5} />
      <StateLight equipment={equipment} x={68} y={21} />
      <Text
        color={hardware.recess}
        maxWidth={138}
        size={11}
        text={equipment.host.name}
        x={78}
        y={25}
      />
      {isDark ? (
        <Power equipment={equipment} x={120} y={92} />
      ) : (
        <>
          <Text
            color={
              first.condition === 'ok'
                ? hardware.text
                : conditionColors[first.condition]
            }
            isBold
            maxWidth={200}
            size={26}
            text={first.text}
            x={22}
            y={66}
          />
          {others.map(({ condition, label, source, text }, index) => (
            <g key={source}>
              <Text
                color={hardware.label}
                maxWidth={196 - text.length * 8}
                size={13}
                text={label}
                x={22}
                y={98 + index * 26}
              />
              <Text
                anchor="end"
                color={
                  condition === 'ok'
                    ? hardware.text
                    : conditionColors[condition]
                }
                isBold
                size={13}
                text={text}
                x={218}
                y={98 + index * 26}
              />
            </g>
          ))}
        </>
      )}
    </Scene>
  );
};

const directions = [
  { arrow: 'M16 12 V26 M10 20 L16 26 L22 20', kind: 'trafficIn', x: 10 },
  { arrow: 'M136 26 V12 M130 18 L136 12 L142 18', kind: 'trafficOut', x: 130 }
] as const;

export const InternetLink = ({ equipment }: DrawingProps): ReactElement => {
  const [reading] = pickReadings(equipment, ['delay'], 1);
  const color = conditionColors[equipment.condition];

  return (
    <Scene>
      {directions.map(({ arrow, kind, x }) => {
        const traffic = findReading(equipment, kind);

        return (
          traffic?.usage !== undefined && (
            <g className="text-text-primary" data-testid={kind} key={kind}>
              <path
                className="stroke-text-secondary"
                d={arrow}
                fill="none"
                strokeLinecap="round"
                strokeWidth={3}
              />
              <Text
                anchor="end"
                color="currentColor"
                isBold
                size={14}
                text={`${Math.round(traffic.usage)}%`}
                x={x + 100}
                y={24}
              />
              <LevelBar
                color={getLevelColor(traffic.condition)}
                usage={traffic.usage}
                width={98}
                x={x + 2}
                y={32}
              />
            </g>
          )
        );
      })}
      <g
        data-testid="link"
        fill="none"
        stroke={color}
        strokeDasharray={isSilent(equipment) ? '4 8' : undefined}
        strokeLinecap="round"
        strokeWidth={6}
      >
        <path d="M58 108 H92 M186 108 H230 M221 99 L230 108 L221 117" />
      </g>
      <rect
        fill={hardware.body}
        height={52}
        rx={4}
        stroke={hardware.edge}
        width={48}
        x={8}
        y={82}
      />
      {range(6).map((index) => (
        <rect
          fill={glass}
          height={9}
          key={index}
          rx={1}
          width={8}
          x={15 + (index % 3) * 13}
          y={91 + Math.floor(index / 3) * 17}
        />
      ))}
      <path
        d="M92 138 Q70 138 70 118 Q70 100 89 98 Q90 62 122 58 Q148 56 160 80 Q188 76 194 108 Q196 138 170 138 Z"
        fill={hardware.body}
        stroke={hardware.edge}
      />
      <StateLight equipment={equipment} radius={5} x={128} y={76} />
      <Plate height={28} reading={reading} size={17} width={94} x={84} y={92} />
    </Scene>
  );
};

const slotsPerRow = 6;
const slotRows = 5;

export const TapeLibrary = ({ equipment }: DrawingProps): ReactElement => {
  const slots = findReading(equipment, 'slots');
  const [reading] = pickReadings(equipment, ['slots'], 1);
  const total = slotsPerRow * slotRows;
  const filled = Math.round((total * (slots?.usage ?? 0)) / 100);

  return (
    <Scene hasFloor>
      <rect
        fill={hardware.body}
        height={138}
        rx={7}
        stroke={hardware.edge}
        width={212}
        x={14}
        y={4}
      />
      <rect
        fill={hardware.recess}
        height={120}
        rx={4}
        width={118}
        x={23}
        y={13}
      />
      {range(total).map((index) => {
        const x = 29 + (index % slotsPerRow) * 18;
        const y = 19 + Math.floor(index / slotsPerRow) * 23;
        const isFilled = index < filled;

        return (
          <g data-testid={isFilled ? 'tape' : undefined} key={index}>
            <rect
              fill={isFilled ? '#5a6785' : hardware.body}
              height={18}
              rx={1.5}
              width={14}
              x={x}
              y={y}
            />
            {isFilled && (
              <rect
                fill={paper}
                height={4}
                rx={1}
                width={10}
                x={x + 2}
                y={y + 3}
              />
            )}
          </g>
        );
      })}
      <Plate reading={reading} width={68} x={150} y={18} />
      {[58, 82].map((y) => (
        <g key={y}>
          <rect
            fill={hardware.recess}
            height={16}
            rx={2}
            width={56}
            x={156}
            y={y}
          />
          <rect
            fill={hardware.outline}
            height={3}
            rx={1}
            width={44}
            x={162}
            y={y + 6.5}
          />
        </g>
      ))}
      <StateLight equipment={equipment} radius={6} x={184} y={120} />
    </Scene>
  );
};

export const DisplayScreen = ({ equipment }: DrawingProps): ReactElement => {
  const [reading] = getMainReadings(equipment, 1);

  return (
    <Scene hasFloor>
      <path
        d="M120 116 V138 M88 139 H152"
        stroke={hardware.outline}
        strokeLinecap="round"
        strokeWidth={8}
      />
      <rect
        fill={hardware.recess}
        height={114}
        rx={6}
        stroke={hardware.edge}
        strokeWidth={2}
        width={220}
        x={10}
        y={5}
      />
      {isSilent(equipment) ? (
        <Power equipment={equipment} x={120} y={62} />
      ) : (
        <g data-testid="picture">
          <rect fill={glass} height={92} rx={2} width={204} x={18} y={13} />
          <circle cx={182} cy={38} fill={paper} r={12} />
          <path
            d="M18 105 V84 L66 44 L106 80 L136 58 L190 105 Z"
            fill="#3f6ea8"
          />
          <path d="M96 105 L156 66 L222 98 V105 Z" fill="#2f8c88" />
          <Plate reading={reading} width={112} x={26} y={76} />
          <StateLight equipment={equipment} x={120} y={112} />
        </g>
      )}
    </Scene>
  );
};

export const PatientMonitor = ({ equipment }: DrawingProps): ReactElement => {
  const heart = findReading(equipment, 'heart');
  const oxygen = findReading(equipment, 'oxygen');
  const curves = [
    {
      color: '#88b922',
      d: 'M22 48 H42 L47 41 L52 48 H60 L66 24 L74 64 L80 48 H96 L101 41 L106 48 H114 L120 24 L128 64 L134 48 H140',
      reading: heart,
      y: 52
    },
    {
      color: hardware.usage,
      d: 'M22 96 Q34 76 46 94 T72 94 T98 94 T124 94 T140 88',
      reading: oxygen,
      y: 98
    }
  ];

  return (
    <Scene>
      <path d="M92 130 H148 L156 146 H84 Z" fill={hardware.empty} />
      <rect
        fill={paper}
        height={128}
        rx={12}
        stroke={hardware.outline}
        strokeWidth={2}
        width={224}
        x={8}
        y={5}
      />
      {!isSilent(equipment) && (heart || oxygen) ? (
        <>
          <rect
            fill={hardware.recess}
            height={102}
            rx={4}
            width={208}
            x={16}
            y={13}
          />
          {curves.map(
            ({ color, d, reading, y }) =>
              reading && (
                <g data-testid="curve" key={color}>
                  <path
                    d={d}
                    fill="none"
                    stroke={color}
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    strokeWidth={3}
                  />
                  <Text
                    anchor="end"
                    color={
                      reading.condition === 'ok'
                        ? color
                        : conditionColors[reading.condition]
                    }
                    isBold
                    maxWidth={72}
                    size={17}
                    text={reading.text}
                    x={218}
                    y={y}
                  />
                </g>
              )
          )}
        </>
      ) : (
        <ReadingsScreen
          equipment={equipment}
          height={102}
          readings={getMainReadings(equipment, 3)}
          step={32}
          width={208}
          x={16}
          y={13}
        />
      )}
      <StateLight equipment={equipment} radius={5} x={120} y={124} />
    </Scene>
  );
};
