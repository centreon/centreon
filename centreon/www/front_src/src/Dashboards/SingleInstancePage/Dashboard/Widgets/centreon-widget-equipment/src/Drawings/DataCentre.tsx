import type { ReactElement } from 'react';

import { getCondition } from '../condition';
import { findReading, getMainReadings } from '../readings';
import Disks from './Disks';
import { conditionColors, hardware } from './palette';
import {
  type DrawingProps,
  ReadingRows,
  range,
  Scene,
  StateLight,
  Text
} from './Scene';
import Vents from './Vents';

export const Storage = ({ equipment }: DrawingProps): ReactElement => {
  const { disks } = equipment.parts;
  const [reading] = getMainReadings(equipment, 1);

  return (
    <Scene hasFloor>
      <rect
        fill={hardware.body}
        height={126}
        rx={8}
        stroke={hardware.edge}
        width={164}
        x={38}
        y={14}
      />
      <Disks height={86} maxDisks={7} parts={disks} width={144} x={49} y={24} />
      {reading && (
        <Text
          color={hardware.label}
          maxWidth={120}
          size={11}
          text={`${reading.label} ${reading.text}`}
          x={49}
          y={130}
        />
      )}
      <StateLight equipment={equipment} x={189} y={126} />
    </Scene>
  );
};

const batteryCells = 5;

export const Ups = ({ equipment }: DrawingProps): ReactElement => {
  const battery = findReading(equipment, 'battery');
  const lines = [
    findReading(equipment, 'runtime'),
    findReading(equipment, 'load')
  ].filter((reading) => reading !== undefined);
  const shown =
    battery || lines.length > 0 ? lines : getMainReadings(equipment, 3);

  return (
    <Scene hasFloor>
      <rect
        fill={hardware.body}
        height={132}
        rx={8}
        stroke={hardware.edge}
        width={128}
        x={56}
        y={8}
      />
      <rect
        fill={hardware.recess}
        height={82}
        rx={4}
        width={108}
        x={66}
        y={17}
      />
      {battery?.usage !== undefined && (
        <g data-testid="battery">
          <rect
            fill="none"
            height={20}
            rx={3}
            stroke={hardware.label}
            strokeWidth={1.5}
            width={48}
            x={74}
            y={24}
          />
          <rect
            fill={hardware.label}
            height={8}
            rx={1}
            width={3}
            x={124}
            y={30}
          />
          {range(batteryCells).map((index) => (
            <rect
              fill={
                index < Math.ceil(((battery.usage ?? 0) * batteryCells) / 100)
                  ? conditionColors[battery.condition]
                  : hardware.empty
              }
              height={14}
              key={index}
              rx={1}
              width={7}
              x={77 + index * 8.7}
              y={27}
            />
          ))}
          <Text
            anchor="end"
            isBold
            size={13}
            text={battery.text}
            x={167}
            y={39}
          />
        </g>
      )}
      <ReadingRows
        readings={shown}
        step={24}
        width={92}
        x={74}
        y={battery ? 49 : 22}
      />
      {range(3).map((index) => (
        <rect
          fill={hardware.recess}
          height={4}
          key={index}
          rx={2}
          width={90}
          x={66}
          y={107 + index * 9}
        />
      ))}
      <StateLight equipment={equipment} x={168} y={118} />
    </Scene>
  );
};

const maxUnits = 8;

// One unit for each service, the problems kept when there are too many.
export const Rack = ({ equipment }: DrawingProps): ReactElement => {
  const services = equipment.services.map((service) => ({
    condition: getCondition(service),
    id: service.id,
    name: service.name
  }));
  const shown = (
    services.length > maxUnits
      ? [
          ...services.filter(({ condition }) => condition !== 'ok'),
          ...services.filter(({ condition }) => condition === 'ok')
        ]
      : services
  ).slice(0, maxUnits);

  return (
    <Scene>
      <rect
        fill={hardware.recess}
        height={136}
        rx={5}
        stroke={hardware.edge}
        strokeWidth={3}
        width={140}
        x={50}
        y={5}
      />
      {shown.map(({ condition, id, name }, index) => (
        <g data-condition={condition} data-testid="unit" key={id}>
          <rect
            fill={hardware.body}
            height={14}
            rx={2}
            width={126}
            x={57}
            y={10 + index * 16}
          />
          <rect
            fill={conditionColors[condition]}
            height={10}
            rx={1}
            width={4}
            x={60}
            y={12 + index * 16}
          />
          <Text
            color={hardware.label}
            maxWidth={110}
            size={10}
            text={name}
            x={69}
            y={20.5 + index * 16}
          />
        </g>
      ))}
      {shown.length === 0 && <Vents height={116} width={116} x={63} y={15} />}
      <rect
        data-testid="state-light"
        fill={conditionColors[equipment.condition]}
        height={4}
        rx={2}
        width={90}
        x={75}
        y={144}
      />
      {[56, 172].map((x) => (
        <rect
          fill={hardware.edge}
          height={6}
          key={x}
          rx={1}
          width={12}
          x={x}
          y={142}
        />
      ))}
    </Scene>
  );
};

const layers = [118, 82, 46];

export const Database = ({ equipment }: DrawingProps): ReactElement => {
  const readings = getMainReadings(equipment, layers.length);

  return (
    <Scene>
      {layers.map((y) => (
        <g key={y}>
          <path
            d={`M40 ${y - 22} V${y + 12} A80 13 0 0 0 200 ${y + 12} V${y - 22} Z`}
            fill={hardware.body}
            stroke={hardware.edge}
          />
          <ellipse
            cx={120}
            cy={y - 22}
            fill={hardware.empty}
            rx={80}
            ry={13}
            stroke={hardware.edge}
          />
        </g>
      ))}
      {readings.map(({ condition, label, source, text }, index) => {
        const y = [...layers].reverse()[index] + 11;

        return (
          <g data-condition={condition} data-testid="reading" key={source}>
            <circle
              cx={52}
              cy={y - 4}
              fill={conditionColors[condition]}
              r={4}
            />
            <Text
              color={hardware.label}
              maxWidth={124 - text.length * 7}
              size={11}
              text={label}
              x={61}
              y={y}
            />
            <Text anchor="end" isBold text={text} x={190} y={y} />
          </g>
        );
      })}
      <StateLight equipment={equipment} radius={5} x={120} y={24} />
    </Scene>
  );
};

const maxMembers = 5;

export const LoadBalancer = ({ equipment }: DrawingProps): ReactElement => {
  const { members } = equipment.parts;
  const sessions = findReading(equipment, 'sessions');
  const shown = (
    members.length > maxMembers
      ? [
          ...members.filter(({ condition }) => condition !== 'ok'),
          ...members.filter(({ condition }) => condition === 'ok')
        ]
      : members
  ).slice(0, maxMembers);
  const step = 146 / Math.max(shown.length, 1);

  return (
    <Scene>
      {shown.map(({ condition, label, usage }, index) => {
        const y = 2 + step * (index + 0.5);
        const color = conditionColors[condition];

        return (
          <g data-condition={condition} data-testid="member" key={label}>
            <path
              d={`M92 75 C116 75 114 ${y} 136 ${y}`}
              fill="none"
              stroke={color}
              strokeDasharray={condition === 'critical' ? '3 6' : undefined}
              strokeLinecap="round"
              strokeWidth={condition === 'critical' ? 2 : 4}
            />
            <rect
              fill={hardware.body}
              height={24}
              rx={4}
              width={100}
              x={136}
              y={y - 12}
            />
            <rect fill={color} height={16} rx={1} width={3} x={139} y={y - 8} />
            <Text
              maxWidth={usage === undefined ? 86 : 54}
              size={11}
              text={label}
              x={147}
              y={y + 4}
            />
            {usage !== undefined && (
              <Text
                anchor="end"
                color={hardware.label}
                size={11}
                text={`${Math.round(usage)}%`}
                x={231}
                y={y + 4}
              />
            )}
          </g>
        );
      })}
      <g transform={shown.length === 0 ? 'translate(66)' : undefined}>
        <path
          d="M4 75 H16"
          stroke={hardware.outline}
          strokeLinecap="round"
          strokeWidth={6}
        />
        <rect
          fill={hardware.body}
          height={66}
          rx={7}
          stroke={hardware.edge}
          width={80}
          x={14}
          y={42}
        />
        {sessions ? (
          <>
            <Text
              anchor="middle"
              isBold
              maxWidth={72}
              size={16}
              text={sessions.text}
              x={54}
              y={69}
            />
            <Text
              anchor="middle"
              color={hardware.label}
              maxWidth={72}
              size={11}
              text={sessions.label}
              x={54}
              y={84}
            />
          </>
        ) : (
          <Vents height={34} width={56} x={27} y={50} />
        )}
        <StateLight equipment={equipment} x={54} y={97} />
      </g>
    </Scene>
  );
};

// Whatever the host is: what its services measure.
export const OtherEquipment = ({ equipment }: DrawingProps): ReactElement => {
  const readings = getMainReadings(equipment, 3);

  return (
    <Scene>
      {[58, 182].map((x) => (
        <path
          d={`M${x} 126 V134`}
          key={x}
          stroke={hardware.outline}
          strokeLinecap="round"
          strokeWidth={8}
        />
      ))}
      <rect
        fill={hardware.body}
        height={104}
        rx={9}
        stroke={hardware.edge}
        width={212}
        x={14}
        y={22}
      />
      <rect
        fill={hardware.recess}
        height={48}
        rx={8}
        width={48}
        x={25}
        y={34}
      />
      <path
        d="M49 42 L65 50 V66 L49 74 L33 66 V50 Z M33 50 L49 58 L65 50 M49 58 V74"
        fill="none"
        stroke={hardware.label}
        strokeLinejoin="round"
        strokeWidth={2}
      />
      <StateLight equipment={equipment} radius={6} x={49} y={102} />
      {readings.length > 0 ? (
        <ReadingRows readings={readings} step={28} width={130} x={85} y={34} />
      ) : (
        <Vents height={80} width={128} x={86} y={34} />
      )}
    </Scene>
  );
};
