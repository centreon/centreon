import type { ReactElement } from 'react';

import type { Equipment } from '../models';
import Faceplate from './Faceplate';
import Ports from './Ports';
import { hardware } from './palette';

interface Props {
  equipment: Equipment;
}

const height = 56;

export const Switch = ({
  equipment: { condition, parts }
}: Props): ReactElement => (
  <Faceplate condition={condition} height={height}>
    <Ports height={36} parts={parts.ports} width={234} x={26} y={10} />
  </Faceplate>
);

const arrowHead = 'l-3.5 -3.5 m3.5 3.5 l-3.5 3.5';

// The usual symbol of a router: a disc with four arrows.
export const Router = ({
  equipment: { condition, parts }
}: Props): ReactElement => (
  <Faceplate condition={condition} height={height}>
    <circle
      cx={49}
      cy={28}
      fill={hardware.recess}
      r={20}
      stroke={hardware.usage}
      strokeWidth={1.5}
    />
    <g
      fill="none"
      stroke={hardware.usage}
      strokeLinecap="round"
      strokeWidth={2}
    >
      {[0, 90, 180, 270].map((angle) => (
        <path
          d={`M53 28 H64 ${arrowHead}`}
          key={angle}
          transform={`rotate(${angle} 49 28)`}
        />
      ))}
    </g>
    <Ports
      height={36}
      maxPorts={24}
      parts={parts.ports}
      width={182}
      x={78}
      y={10}
    />
  </Faceplate>
);

const bricks: Array<[number, number, number]> = [
  [28, 10, 21],
  [51, 10, 21],
  [28, 20, 9],
  [39, 20, 21],
  [62, 20, 10],
  [28, 30, 21],
  [51, 30, 21],
  [28, 40, 9],
  [39, 40, 21],
  [62, 40, 10]
];

export const Firewall = ({
  equipment: { condition, parts }
}: Props): ReactElement => (
  <Faceplate condition={condition} height={height}>
    {bricks.map(([x, y, width]) => (
      <rect
        fill="#d9704a"
        height={8}
        key={`${x}-${y}`}
        rx={1}
        width={width}
        x={x}
        y={y}
      />
    ))}
    <Ports
      height={36}
      maxPorts={24}
      parts={parts.ports}
      width={178}
      x={82}
      y={10}
    />
  </Faceplate>
);
