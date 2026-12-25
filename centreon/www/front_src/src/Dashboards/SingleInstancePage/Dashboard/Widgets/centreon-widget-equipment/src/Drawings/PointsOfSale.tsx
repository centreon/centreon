import type { ReactElement } from 'react';

import type { Reading } from '../models';
import { findReadings, getMainReadings } from '../readings';
import { conditionColors, glass, hardware, paper } from './palette';
import {
  type DrawingProps,
  isSilent,
  LevelColumn,
  Power,
  range,
  Scene,
  StateLight,
  Text
} from './Scene';

interface DisplayProps extends DrawingProps {
  height: number;
  reading?: Reading;
  width: number;
  x: number;
  y: number;
}

const Display = ({
  equipment,
  height,
  reading,
  width,
  x,
  y
}: DisplayProps): ReactElement => {
  const isOff = isSilent(equipment);
  const middle = { x: x + width / 2, y: y + height / 2 };

  return (
    <g>
      <rect
        fill={isOff ? hardware.recess : glass}
        height={height}
        rx={4}
        width={width}
        x={x}
        y={y}
      />
      {isOff && <Power equipment={equipment} x={middle.x} y={middle.y + 2} />}
      {!isOff && reading && (
        <>
          <Text
            anchor="middle"
            color={hardware.recess}
            isBold
            maxWidth={width - 6}
            size={15}
            text={reading.text}
            x={middle.x}
            y={middle.y + 1}
          />
          <Text
            anchor="middle"
            color={hardware.body}
            maxWidth={width - 6}
            size={11}
            text={reading.label}
            x={middle.x}
            y={middle.y + 15}
          />
        </>
      )}
    </g>
  );
};

const actionKeys = ['#e04a4a', '#f2c200', '#5f9c1a'];

export const PaymentTerminal = ({ equipment }: DrawingProps): ReactElement => (
  <Scene>
    <rect
      fill={hardware.body}
      height={134}
      rx={12}
      stroke={hardware.edge}
      width={104}
      x={68}
      y={6}
    />
    <Display
      equipment={equipment}
      height={48}
      reading={getMainReadings(equipment, 1)[0]}
      width={84}
      x={78}
      y={16}
    />
    {range(12).map((index) => (
      <rect
        fill={actionKeys[index - 9] ?? hardware.label}
        height={9}
        key={index}
        rx={2}
        width={24}
        x={80 + (index % 3) * 28}
        y={71 + Math.floor(index / 3) * 13}
      />
    ))}
    <rect fill={hardware.recess} height={8} rx={2} width={60} x={86} y={126} />
    <StateLight equipment={equipment} x={158} y={130} />
    <path d="M94 130 H138 V146 H94 Z" fill={paper} stroke={hardware.outline} />
  </Scene>
);

const maxCassettes = 5;

export const Atm = ({ equipment }: DrawingProps): ReactElement => {
  const cassettes = findReadings(equipment, 'cash').slice(0, maxCassettes);
  const step = 116 / Math.max(cassettes.length, 4);

  return (
    <Scene hasFloor>
      <rect
        fill={hardware.body}
        height={134}
        rx={8}
        stroke={hardware.edge}
        width={140}
        x={50}
        y={6}
      />
      <Display
        equipment={equipment}
        height={52}
        reading={getMainReadings(equipment, 4).find(
          (reading) => !cassettes.includes(reading)
        )}
        width={78}
        x={60}
        y={16}
      />
      <rect
        fill={hardware.recess}
        height={7}
        rx={2}
        width={32}
        x={148}
        y={22}
      />
      <StateLight equipment={equipment} x={164} y={45} />
      <rect
        fill={hardware.recess}
        height={7}
        rx={2}
        width={32}
        x={148}
        y={58}
      />
      {cassettes.length > 0 ? (
        cassettes.map(({ condition, label, source, usage = 0 }, index) => (
          <LevelColumn
            color={conditionColors[condition]}
            height={34}
            key={source + label}
            usage={usage}
            width={step - 5}
            x={62 + index * step}
            y={80}
          />
        ))
      ) : (
        <rect
          fill={hardware.recess}
          height={34}
          rx={3}
          width={116}
          x={62}
          y={80}
        />
      )}
      <rect
        fill={hardware.recess}
        height={8}
        rx={2}
        width={84}
        x={78}
        y={124}
      />
    </Scene>
  );
};
