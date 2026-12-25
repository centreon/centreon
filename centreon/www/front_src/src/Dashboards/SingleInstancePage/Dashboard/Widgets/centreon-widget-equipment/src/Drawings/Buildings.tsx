import type { ReactElement } from 'react';

import { isProblem } from '../condition';
import { findReading, pickReadings } from '../readings';
import { conditionColors, glass, hardware, machine, paper } from './palette';
import {
  type DrawingProps,
  isSilent,
  Plate,
  range,
  Scene,
  StateLight,
  Text
} from './Scene';

export const AirConditioner = ({ equipment }: DrawingProps): ReactElement => {
  const [reading] = pickReadings(equipment, ['temperature'], 1);

  return (
    <Scene>
      <rect
        fill={paper}
        height={72}
        rx={10}
        stroke={hardware.outline}
        strokeWidth={2}
        width={212}
        x={14}
        y={10}
      />
      <rect fill={hardware.body} height={10} rx={5} width={184} x={28} y={62} />
      {reading && (
        <Text
          color={hardware.recess}
          isBold
          maxWidth={160}
          size={22}
          text={reading.text}
          x={30}
          y={45}
        />
      )}
      <StateLight equipment={equipment} radius={6} x={206} y={30} />
      {!isSilent(equipment) &&
        [58, 100, 142, 184].map((x) => (
          <path
            d={`M${x} 92 Q${x - 10} 104 ${x} 115 T${x} 138`}
            data-testid="flow"
            fill="none"
            key={x}
            stroke={hardware.usage}
            strokeLinecap="round"
            strokeWidth={5}
          />
        ))}
    </Scene>
  );
};

export const Elevator = ({ equipment }: DrawingProps): ReactElement => {
  const floor = findReading(equipment, 'floor');

  return (
    <Scene>
      <rect
        fill={hardware.body}
        height={146}
        rx={4}
        stroke={hardware.edge}
        width={128}
        x={48}
        y={2}
      />
      <rect fill={hardware.recess} height={24} rx={3} width={56} x={84} y={8} />
      {floor && !isSilent(equipment) && (
        <Text
          anchor="middle"
          isBold
          maxWidth={52}
          size={18}
          text={floor.text}
          x={112}
          y={27}
        />
      )}
      <rect
        fill={hardware.recess}
        height={110}
        rx={2}
        width={104}
        x={60}
        y={38}
      />
      {[62, 113].map((x) => (
        <rect
          fill="#b9c0d0"
          height={108}
          key={x}
          rx={1}
          width={49}
          x={x}
          y={40}
        />
      ))}
      <rect
        fill={paper}
        height={42}
        rx={5}
        stroke={hardware.outline}
        width={22}
        x={188}
        y={68}
      />
      <StateLight equipment={equipment} radius={6} x={199} y={81} />
      <circle cx={199} cy={98} fill={hardware.label} r={5} />
    </Scene>
  );
};

export const AccessDoor = ({ equipment }: DrawingProps): ReactElement => (
  <Scene hasFloor>
    <rect fill={hardware.empty} height={138} rx={3} width={96} x={40} y={4} />
    <rect fill={hardware.body} height={130} rx={2} width={80} x={48} y={12} />
    <rect fill={glass} height={46} rx={2} width={52} x={62} y={24} />
    <rect fill={hardware.label} height={22} rx={3} width={9} x={112} y={82} />
    <rect
      fill={hardware.body}
      height={70}
      rx={8}
      stroke={hardware.edge}
      width={52}
      x={156}
      y={46}
    />
    <rect
      data-testid="state-light"
      fill={conditionColors[equipment.condition]}
      height={8}
      rx={3}
      width={36}
      x={164}
      y={55}
    />
    <rect
      fill={paper}
      height={24}
      rx={3}
      stroke={hardware.label}
      width={36}
      x={164}
      y={76}
    />
    <circle cx={173} cy={88} fill={hardware.outline} r={4.5} />
    <path
      d="M182 85 H195 M182 92 H195"
      stroke={hardware.outline}
      strokeLinecap="round"
      strokeWidth={2.5}
    />
  </Scene>
);

const smokeService = /smoke|fire|alarm|fumee|incendie/i;

export const SmokeDetector = ({ equipment }: DrawingProps): ReactElement => {
  const hasSmoke = equipment.services.some(
    ({ name, status }) => smokeService.test(name) && isProblem(status)
  );

  return (
    <Scene>
      <rect fill={hardware.label} height={8} rx={2} width={216} x={12} y={6} />
      <path
        d="M54 14 H186 L176 52 Q172 66 156 66 H84 Q68 66 64 52 Z"
        fill={paper}
        stroke={hardware.outline}
        strokeWidth={2}
      />
      {range(6).map((index) => (
        <rect
          fill={hardware.body}
          height={13}
          key={index}
          rx={2}
          width={9}
          x={76 + index * 14}
          y={40}
        />
      ))}
      <StateLight equipment={equipment} radius={6} x={168} y={28} />
      {hasSmoke &&
        [88, 120, 152].map((x) => (
          <path
            className="stroke-text-secondary"
            d={`M${x} 142 Q${x - 14} 126 ${x} 110 T${x} 80`}
            data-testid="smoke"
            fill="none"
            key={x}
            strokeLinecap="round"
            strokeWidth={6}
          />
        ))}
    </Scene>
  );
};

export const StreetLight = ({ equipment }: DrawingProps): ReactElement => {
  const [reading] = pickReadings(equipment, ['power'], 1);
  const isOn = !isSilent(equipment);

  return (
    <Scene hasFloor>
      {isOn && (
        <path
          d="M136 24 H178 L222 140 H94 Z"
          data-testid="beam"
          fill="#ffe48a"
          opacity={0.6}
        />
      )}
      <path
        d="M74 141 V32 Q74 13 94 13 H132"
        fill="none"
        stroke={hardware.outline}
        strokeWidth={8}
      />
      <rect fill={hardware.body} height={22} rx={2} width={20} x={64} y={119} />
      <path d="M126 6 H172 Q184 6 184 20 H126 Z" fill={hardware.body} />
      <rect
        fill={isOn ? machine : hardware.outline}
        height={6}
        rx={2}
        width={46}
        x={134}
        y={20}
      />
      <StateLight equipment={equipment} radius={6} x={74} y={62} />
      <Plate reading={reading} width={86} x={114} y={84} />
    </Scene>
  );
};

const productColors = ['#d6408f', '#2f8c88', '#f2c200', '#3f6ea8', '#ffffff'];

export const RefrigeratedDisplay = ({
  equipment
}: DrawingProps): ReactElement => {
  const [reading] = pickReadings(equipment, ['temperature'], 1);

  return (
    <Scene hasFloor>
      <rect
        fill={hardware.body}
        height={138}
        rx={7}
        stroke={hardware.edge}
        width={172}
        x={34}
        y={4}
      />
      <StateLight equipment={equipment} radius={6} x={52} y={21} />
      <Plate reading={reading} size={15} width={104} x={68} y={9} />
      {[42, 122].map((left) => (
        <g key={left}>
          <rect
            fill={isSilent(equipment) ? hardware.empty : glass}
            height={92}
            rx={3}
            stroke={hardware.empty}
            strokeWidth={3}
            width={76}
            x={left}
            y={40}
          />
          {range(3).map((shelf) => (
            <g key={shelf}>
              {productColors.map((color, index) => (
                <rect
                  fill={productColors[(index + shelf) % productColors.length]}
                  height={15}
                  key={color}
                  rx={2}
                  width={9}
                  x={left + 8 + index * 13}
                  y={51 + shelf * 28}
                />
              ))}
              <rect
                fill={hardware.outline}
                height={3}
                width={76}
                x={left}
                y={66 + shelf * 28}
              />
            </g>
          ))}
        </g>
      ))}
    </Scene>
  );
};
