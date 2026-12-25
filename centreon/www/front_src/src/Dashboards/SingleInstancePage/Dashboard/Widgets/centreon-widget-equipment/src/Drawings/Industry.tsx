import type { ReactElement } from 'react';

import { getCondition } from '../condition';
import type { Reading } from '../models';
import { findReading, getMainReadings } from '../readings';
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
  range,
  Scene,
  StateLight,
  Text,
  Wheel
} from './Scene';

const lightsPerModule = 16;
const maxModules = 3;

// One light for each service.
export const Plc = ({ equipment }: DrawingProps): ReactElement => {
  const lights = equipment.services.map((service) => ({
    condition: getCondition(service),
    id: service.id
  }));
  const modules = Math.min(
    Math.max(Math.ceil(lights.length / lightsPerModule), 1),
    maxModules
  );
  const left = 120 - (52 + modules * 48) / 2;

  return (
    <Scene>
      <rect
        fill={hardware.label}
        height={10}
        rx={2}
        width={68 + modules * 48}
        x={left - 8}
        y={70}
      />
      <rect
        fill={hardware.body}
        height={116}
        rx={4}
        width={48}
        x={left}
        y={17}
      />
      <StateLight equipment={equipment} radius={7} x={left + 24} y={42} />
      <rect
        fill={hardware.recess}
        height={26}
        rx={2}
        width={30}
        x={left + 9}
        y={92}
      />
      {range(modules).map((module) => (
        <rect
          fill={hardware.body}
          height={116}
          key={module}
          rx={4}
          width={44}
          x={left + 52 + module * 48}
          y={17}
        />
      ))}
      {range(modules * lightsPerModule).map((index) => {
        const light = lights[index];
        const module = Math.floor(index / lightsPerModule);
        const rank = index % lightsPerModule;

        return (
          <rect
            data-condition={light?.condition}
            data-testid={light ? 'light' : undefined}
            fill={light ? conditionColors[light.condition] : hardware.empty}
            height={8}
            key={light?.id ?? `empty-${index}`}
            rx={1}
            width={12}
            x={left + 60 + module * 48 + (rank % 2) * 16}
            y={29 + Math.floor(rank / 2) * 12}
          />
        );
      })}
    </Scene>
  );
};

export const Pump = ({ equipment }: DrawingProps): ReactElement => {
  const reading =
    findReading(equipment, 'pressure') ?? getMainReadings(equipment, 1)[0];
  const color = conditionColors[equipment.condition];

  return (
    <Scene hasFloor>
      <g fill="none" strokeLinecap="round" strokeLinejoin="round">
        <path
          d="M12 104 H76 M104 70 V22 H228"
          stroke={hardware.outline}
          strokeWidth={16}
        />
        {!isSilent(equipment) && (
          <path
            d="M12 104 H76 M104 70 V22 H228"
            data-testid="flow"
            stroke={hardware.usage}
            strokeWidth={7}
          />
        )}
      </g>
      <rect fill={hardware.body} height={56} rx={7} width={78} x={134} y={72} />
      {range(6).map((index) => (
        <rect
          fill={hardware.recess}
          height={44}
          key={index}
          rx={2}
          width={4}
          x={146 + index * 10}
          y={78}
        />
      ))}
      <rect
        fill={hardware.empty}
        height={12}
        rx={2}
        width={64}
        x={140}
        y={128}
      />
      <circle
        cx={104}
        cy={100}
        fill={hardware.body}
        r={34}
        stroke={hardware.edge}
        strokeWidth={2}
      />
      <circle cx={104} cy={100} fill={hardware.recess} r={24} />
      {range(5).map((blade) => (
        <path
          d="M104 100 Q112 88 104 78"
          fill="none"
          key={blade}
          stroke={color}
          strokeLinecap="round"
          strokeWidth={5}
          transform={`rotate(${blade * 72} 104 100)`}
        />
      ))}
      <StateLight equipment={equipment} radius={5} x={104} y={100} />
      {reading && (
        <g>
          <rect
            fill={hardware.recess}
            height={24}
            rx={4}
            width={84}
            x={134}
            y={40}
          />
          <Text
            anchor="middle"
            isBold
            maxWidth={78}
            size={14}
            text={reading.text}
            x={176}
            y={57}
          />
        </g>
      )}
    </Scene>
  );
};

const tankTop = 18;
const tankHeight = 112;

export const Tank = ({ equipment }: DrawingProps): ReactElement => {
  const level = findReading(equipment, 'level');
  const reading = level ?? getMainReadings(equipment, 1)[0];
  const usage = level?.usage ?? 0;
  const surface = tankTop + tankHeight * (1 - usage / 100);
  const clipId = `tank-${equipment.host.id}`;

  return (
    <Scene hasFloor>
      <path
        d="M72 132 V139 M168 132 V139"
        stroke={hardware.body}
        strokeLinecap="round"
        strokeWidth={8}
      />
      <clipPath id={clipId}>
        <rect height={tankHeight} rx={18} width={118} x={61} y={tankTop} />
      </clipPath>
      <rect
        fill={paper}
        height={122}
        rx={22}
        stroke={hardware.body}
        strokeWidth={5}
        width={128}
        x={56}
        y={13}
      />
      {level && (
        <path
          clipPath={`url(#${clipId})`}
          d={`M61 ${surface} q15 -7 30 0 t30 0 t30 0 t30 0 V${tankTop + tankHeight} H61 Z`}
          data-testid="level"
          fill={getLevelColor(level.condition)}
        />
      )}
      <path
        d="M61 102 H74 M61 74 H74 M61 46 H74"
        stroke={hardware.outline}
        strokeWidth={2}
      />
      {reading && (
        <g>
          <rect
            fill={hardware.recess}
            height={32}
            rx={6}
            width={84}
            x={82}
            y={58}
          />
          <Text
            anchor="middle"
            isBold
            maxWidth={80}
            size={20}
            text={reading.text}
            x={124}
            y={81}
          />
        </g>
      )}
      <StateLight equipment={equipment} radius={5} x={162} y={32} />
    </Scene>
  );
};

const coldest = -30;
const hottest = 60;

const toCelsius = ({ unit, value }: Reading): number =>
  unit.endsWith('F') ? ((value - 32) * 5) / 9 : value;

export const EnvironmentSensor = ({
  equipment
}: DrawingProps): ReactElement => {
  const temperature = findReading(equipment, 'temperature');
  const humidity = findReading(equipment, 'humidity');
  const main = temperature ?? humidity ?? getMainReadings(equipment, 1)[0];
  const color = getLevelColor(temperature?.condition ?? equipment.condition);
  const share = temperature
    ? Math.min(
        Math.max((toCelsius(temperature) - coldest) / (hottest - coldest), 0),
        1
      )
    : 0;

  return (
    <Scene>
      <rect
        fill={paper}
        height={126}
        rx={14}
        stroke={hardware.outline}
        strokeWidth={2}
        width={160}
        x={40}
        y={12}
      />
      <StateLight equipment={equipment} radius={5} x={185} y={27} />
      {temperature && (
        <g data-testid="thermometer">
          <rect
            fill={hardware.empty}
            height={74}
            rx={7}
            width={14}
            x={56}
            y={28}
          />
          <circle cx={63} cy={108} fill={hardware.empty} r={14} />
          <circle cx={63} cy={108} fill={color} r={9} />
          <rect
            fill={color}
            height={12 + share * 58}
            rx={3}
            width={6}
            x={60}
            y={92 - share * 58}
          />
        </g>
      )}
      {main && (
        <Text
          anchor={temperature ? 'start' : 'middle'}
          color={hardware.recess}
          isBold
          maxWidth={104}
          size={22}
          text={main.text}
          x={temperature ? 86 : 120}
          y={65}
        />
      )}
      {temperature && humidity && (
        <g>
          <path
            d="M95 84 Q104 95 104 101 A9 9 0 0 1 86 101 Q86 95 95 84 Z"
            fill={hardware.usage}
          />
          <Text
            color={hardware.recess}
            isBold
            size={17}
            text={humidity.text}
            x={111}
            y={106}
          />
        </g>
      )}
    </Scene>
  );
};

export const EvCharger = ({ equipment }: DrawingProps): ReactElement => {
  const power = findReading(equipment, 'power');
  const charge = findReading(equipment, 'battery');
  const main = power ?? charge ?? getMainReadings(equipment, 1)[0];
  const second = power ? charge : undefined;

  return (
    <Scene hasFloor>
      <rect
        fill={hardware.body}
        height={126}
        rx={8}
        stroke={hardware.edge}
        width={76}
        x={24}
        y={14}
      />
      <rect
        fill={hardware.recess}
        height={46}
        rx={4}
        width={62}
        x={31}
        y={23}
      />
      {main && (
        <Text
          anchor="middle"
          isBold
          maxWidth={58}
          size={14}
          text={main.text}
          x={62}
          y={second ? 43 : 51}
        />
      )}
      {second && (
        <Text
          anchor="middle"
          color={hardware.label}
          maxWidth={58}
          text={second.text}
          x={62}
          y={60}
        />
      )}
      <path
        d="M65 78 L51 98 H62 L57 116 L75 94 H64 L69 78 Z"
        data-testid="state-light"
        fill={conditionColors[equipment.condition]}
      />
      <path
        d="M100 60 C130 60 106 116 134 114"
        fill="none"
        stroke={hardware.outline}
        strokeWidth={4}
      />
      <path
        d="M126 128 V104 Q128 96 140 94 L156 74 Q160 70 166 70 H218 V128 Z"
        fill={hardware.body}
      />
      <path
        d="M148 94 L162 78 H180 V94 Z M186 78 H218 V94 H186 Z"
        fill={glass}
      />
      <Wheel x={156} y={128} />
      <Wheel x={206} y={128} />
    </Scene>
  );
};
