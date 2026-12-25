import type { ReactElement } from 'react';

import { getCondition } from '../condition';
import { keepWorst } from '../parts';
import { findReading, pickReadings } from '../readings';
import { conditionColors, glass, hardware, machine, paper } from './palette';
import {
  type DrawingProps,
  isSilent,
  Plate,
  ReadingsScreen,
  range,
  Scene,
  StateLight,
  Text
} from './Scene';

export const WindTurbine = ({ equipment }: DrawingProps): ReactElement => {
  const [first, second] = pickReadings(equipment, ['power', 'wind'], 2);

  return (
    <Scene hasFloor>
      <path
        d="M76 142 L81 54 H87 L92 142 Z"
        fill={paper}
        stroke={hardware.outline}
        strokeWidth={1.5}
      />
      {[15, 135, 255].map((angle) => (
        <path
          className="stroke-background-paper"
          d="M81 48 Q74 26 84 2 Q92 26 87 48 Z"
          fill={hardware.body}
          key={angle}
          transform={`rotate(${angle} 84 50)`}
        />
      ))}
      <StateLight equipment={equipment} radius={7} x={84} y={50} />
      {!isSilent(equipment) && (
        <path
          d="M160 34 H200 Q210 34 210 26 Q210 18 202 18 M148 46 H188"
          data-testid="wind"
          fill="none"
          stroke={hardware.usage}
          strokeLinecap="round"
          strokeWidth={4}
        />
      )}
      <Plate reading={first} width={88} x={138} y={76} />
      <Plate reading={second} width={88} x={138} y={106} />
    </Scene>
  );
};

const maxPanels = 40;

// The corner of a cell on a panel drawn in perspective.
const getCorner = (u: number, v: number): string =>
  `${46 - 28 * v + (108 + 56 * v) * u} ${36 + 78 * v}`;

// One cell for each panel or string monitored.
export const SolarPanels = ({ equipment }: DrawingProps): ReactElement => {
  const panels = keepWorst(equipment.parts.members, maxPanels);
  const [reading] = pickReadings(equipment, ['power'], 1);
  const count = Math.max(panels.length, 12);
  const rows = count > 24 ? 4 : 3;
  const columns = Math.ceil(count / rows);

  return (
    <Scene hasFloor>
      <circle cx={208} cy={26} fill={machine} r={12} />
      {range(8).map((index) => (
        <path
          d="M208 9 V4"
          key={index}
          stroke={machine}
          strokeLinecap="round"
          strokeWidth={3}
          transform={`rotate(${index * 45} 208 26)`}
        />
      ))}
      <path
        d="M70 114 V140 M130 114 V140"
        stroke={hardware.outline}
        strokeLinecap="round"
        strokeWidth={6}
      />
      <path
        d="M42 32 H158 L188 118 H12 Z"
        fill={hardware.body}
        stroke={hardware.edge}
        strokeLinejoin="round"
        strokeWidth={2}
      />
      {range(rows * columns).map((index) => {
        const panel = panels[index];
        const left = (index % columns) + 0.07;
        const top = Math.floor(index / columns) + 0.08;
        const corners = [
          [left, top],
          [left + 0.86, top],
          [left + 0.86, top + 0.84],
          [left, top + 0.84]
        ].map(([x, y]) => getCorner(x / columns, y / rows));

        return (
          <path
            d={`M${corners.join(' L')} Z`}
            data-condition={panel?.condition}
            data-testid={panel ? 'panel' : undefined}
            fill={
              panel && panel.condition !== 'ok'
                ? conditionColors[panel.condition]
                : '#3f6ea8'
            }
            key={panel?.label ?? `cell-${index}`}
            opacity={panels.length > 0 && !panel ? 0.25 : 1}
          />
        );
      })}
      <StateLight equipment={equipment} radius={5} x={208} y={66} />
      <Plate reading={reading} size={13} width={64} x={174} y={86} />
    </Scene>
  );
};

export const Generator = ({ equipment }: DrawingProps): ReactElement => (
  <Scene hasFloor>
    <path
      d="M184 30 V13 H200"
      fill="none"
      stroke={hardware.outline}
      strokeLinecap="round"
      strokeLinejoin="round"
      strokeWidth={8}
    />
    <rect
      fill={hardware.body}
      height={100}
      rx={7}
      stroke={hardware.edge}
      width={208}
      x={16}
      y={28}
    />
    <rect fill={hardware.empty} height={12} rx={2} width={180} x={30} y={128} />
    <ReadingsScreen
      equipment={equipment}
      height={64}
      readings={pickReadings(equipment, ['fuel', 'rotation'], 2)}
      width={118}
      x={26}
      y={38}
    />
    {range(7).map((index) => (
      <rect
        fill={hardware.recess}
        height={64}
        key={index}
        rx={2}
        width={5}
        x={154 + index * 9}
        y={38}
      />
    ))}
    <StateLight equipment={equipment} radius={5} x={34} y={115} />
  </Scene>
);

const maxBreakers = 24;

// One breaker for each circuit monitored, or for each service without any.
export const ElectricalPanel = ({ equipment }: DrawingProps): ReactElement => {
  const { members } = equipment.parts;
  const breakers = keepWorst(
    members.length > 0
      ? members
      : equipment.services.map((service) => ({
          condition: getCondition(service),
          label: String(service.id)
        })),
    maxBreakers
  );
  const columns = Math.min(Math.max(Math.ceil(breakers.length / 3), 4), 8);
  const step = 152 / columns;

  return (
    <Scene>
      <rect
        fill={paper}
        height={140}
        rx={7}
        stroke={hardware.outline}
        strokeWidth={2}
        width={176}
        x={32}
        y={5}
      />
      <rect
        data-testid="state-light"
        fill={conditionColors[equipment.condition]}
        height={4}
        rx={2}
        width={152}
        x={44}
        y={12}
      />
      {range(3).map((row) => (
        <rect
          fill={hardware.label}
          height={5}
          key={row}
          rx={1}
          width={160}
          x={40}
          y={37 + row * 40}
        />
      ))}
      {range(columns * 3).map((index) => {
        const breaker = breakers[index];
        const x = 44 + (index % columns) * step + (step - 16) / 2;
        const y = 22 + Math.floor(index / columns) * 40;
        // A breaker at fault is drawn tripped: its lever is down.
        const isTripped = breaker && breaker.condition !== 'ok';

        return (
          <g
            data-condition={breaker?.condition}
            data-testid={breaker ? 'breaker' : undefined}
            key={breaker?.label ?? `free-${index}`}
          >
            <rect
              fill={breaker ? hardware.body : hardware.label}
              height={35}
              rx={2}
              width={16}
              x={x}
              y={y}
            />
            {breaker && (
              <>
                <rect
                  fill={
                    isTripped
                      ? conditionColors[breaker.condition]
                      : hardware.label
                  }
                  height={12}
                  rx={1.5}
                  width={8}
                  x={x + 4}
                  y={y + (isTripped ? 19 : 5)}
                />
                <circle
                  cx={x + 8}
                  cy={y + (isTripped ? 9 : 27)}
                  fill={conditionColors[breaker.condition]}
                  r={2.5}
                />
              </>
            )}
          </g>
        );
      })}
    </Scene>
  );
};

export const Transformer = ({ equipment }: DrawingProps): ReactElement => (
  <Scene hasFloor>
    {[84, 120, 156].map((x) => (
      <g key={x}>
        <rect
          fill={hardware.outline}
          height={30}
          rx={2}
          width={6}
          x={x - 3}
          y={6}
        />
        {range(3).map((ring) => (
          <rect
            fill={paper}
            height={5}
            key={ring}
            rx={2}
            stroke={hardware.outline}
            width={18}
            x={x - 9}
            y={11 + ring * 8}
          />
        ))}
      </g>
    ))}
    {[24, 34, 44, 190, 200, 210].map((x) => (
      <rect
        fill={hardware.empty}
        height={76}
        key={x}
        rx={2}
        width={6}
        x={x}
        y={48}
      />
    ))}
    <rect
      fill={hardware.body}
      height={100}
      rx={6}
      stroke={hardware.edge}
      width={132}
      x={54}
      y={36}
    />
    <rect fill={hardware.empty} height={6} rx={2} width={128} x={56} y={136} />
    <ReadingsScreen
      equipment={equipment}
      height={62}
      readings={pickReadings(equipment, ['temperature', 'load'], 2)}
      width={116}
      x={62}
      y={44}
    />
    <StateLight equipment={equipment} radius={5} x={120} y={121} />
  </Scene>
);

const dialLength = 126;

export const EnergyMeter = ({ equipment }: DrawingProps): ReactElement => {
  const energy = findReading(equipment, 'energy');
  const [reading] = pickReadings(equipment, ['power'], 1);
  const color = conditionColors[reading?.condition ?? equipment.condition];

  return (
    <Scene>
      <rect
        fill={paper}
        height={140}
        rx={14}
        stroke={hardware.outline}
        strokeWidth={2}
        width={136}
        x={52}
        y={5}
      />
      <rect fill={glass} height={30} rx={4} width={112} x={64} y={15} />
      {energy && (
        <Text
          anchor="middle"
          color={hardware.recess}
          isBold
          maxWidth={106}
          size={15}
          text={energy.text}
          x={120}
          y={35}
        />
      )}
      <path
        d="M80 112 A40 40 0 1 1 160 112"
        fill="none"
        opacity={0.25}
        stroke={hardware.outline}
        strokeLinecap="round"
        strokeWidth={9}
      />
      {reading?.usage !== undefined && (
        <path
          d="M80 112 A40 40 0 0 1 160 112"
          data-testid="level"
          fill="none"
          stroke={color}
          strokeDasharray={`${(dialLength * reading.usage) / 100} ${dialLength}`}
          strokeWidth={9}
        />
      )}
      {reading && (
        <Text
          anchor="middle"
          color={hardware.recess}
          isBold
          maxWidth={72}
          size={16}
          text={reading.text}
          x={120}
          y={108}
        />
      )}
      <StateLight equipment={equipment} radius={5} x={120} y={130} />
    </Scene>
  );
};
