import type { ReactElement } from 'react';

import type { Equipment } from '../models';
import Disks from './Disks';
import Faceplate from './Faceplate';
import Gauge from './Gauge';
import Ports from './Ports';
import { conditionColors, hardware } from './palette';
import Vents from './Vents';

interface Props {
  equipment: Equipment;
}

const Gauges = ({
  equipment: { parts },
  width
}: Props & { width: number }): ReactElement => {
  const hasGauge =
    parts.cpu?.usage !== undefined || parts.memory?.usage !== undefined;

  return hasGauge ? (
    <g>
      <rect
        fill={hardware.recess}
        height={52}
        rx={3}
        width={width}
        x={24}
        y={8}
      />
      <Gauge label="CPU" part={parts.cpu} width={width - 12} x={30} y={12} />
      <Gauge label="MEM" part={parts.memory} width={width - 12} x={30} y={36} />
    </g>
  ) : (
    <Vents height={52} width={width} x={26} y={8} />
  );
};

export const Server = ({ equipment }: Props): ReactElement => (
  <Faceplate condition={equipment.condition} height={68}>
    <Gauges equipment={equipment} width={84} />
    <Disks
      height={52}
      parts={equipment.parts.disks}
      width={146}
      x={116}
      y={8}
    />
  </Faceplate>
);

const maxVms = 48;

// One cell per virtual machine: lit when it runs, hollow when it is off.
const VmCells = ({ on, off }: { off: number; on: number }): ReactElement => {
  const total = Math.min(on + off, maxVms);
  const columns = total <= 12 ? Math.max(Math.ceil(total / 2), 4) : 12;
  const rows = Math.max(Math.ceil(total / columns), 1);
  const width = 146 / columns - 3;
  const height = Math.min(52 / rows - 3, 24);

  return (
    <g>
      {Array.from({ length: total }, (_, index) => {
        const isOn = index < on;

        return (
          <rect
            data-testid={isOn ? 'vm-on' : 'vm-off'}
            fill={isOn ? conditionColors.ok : 'none'}
            height={height}
            // biome-ignore lint/suspicious/noArrayIndexKey: a cell is only a rank
            key={index}
            rx={2}
            stroke={isOn ? 'none' : hardware.outline}
            strokeDasharray="2 2"
            width={width}
            x={117 + (index % columns) * (width + 3)}
            y={8 + Math.floor(index / columns) * (height + 3)}
          />
        );
      })}
    </g>
  );
};

export const Esx = ({ equipment }: Props): ReactElement => {
  const { ports, vms } = equipment.parts;

  return (
    <Faceplate condition={equipment.condition} height={92}>
      <Gauges equipment={equipment} width={84} />
      {vms ? (
        <VmCells {...vms} />
      ) : (
        <Vents height={52} width={146} x={116} y={8} />
      )}
      <Ports height={16} maxPorts={8} parts={ports} width={238} x={24} y={68} />
    </Faceplate>
  );
};

const datastoreWidth = 26;

// The datastores vCenter manages, each filled up to its real use.
export const Vcenter = ({
  equipment: { condition, parts }
}: Props): ReactElement => {
  const shown = parts.disks.slice(0, 7);

  return (
    <Faceplate condition={condition} height={92}>
      <rect
        fill={hardware.recess}
        height={76}
        rx={4}
        width={238}
        x={24}
        y={8}
      />
      {shown.length === 0 && <Vents height={56} width={220} x={34} y={18} />}
      {shown.map(({ condition: diskCondition, label, usage = 0 }, index) => {
        const slot = 224 / Math.max(shown.length, 4);
        const x = 31 + index * slot + (slot - datastoreWidth) / 2;
        const level = 60 - (usage * 38) / 100;
        const color =
          diskCondition === 'ok'
            ? hardware.usage
            : conditionColors[diskCondition];
        const bottom = `a13 4 0 0 0 ${datastoreWidth} 0`;

        return (
          <g data-condition={diskCondition} data-testid="datastore" key={label}>
            <path d={`M${x} 22 V60 ${bottom} V22 Z`} fill={hardware.empty} />
            <path d={`M${x} ${level} V60 ${bottom} V${level} Z`} fill={color} />
            <ellipse
              cx={x + 13}
              cy={level}
              fill={color}
              rx={13}
              ry={4}
              stroke={hardware.recess}
              strokeWidth={0.7}
            />
            <ellipse
              cx={x + 13}
              cy={22}
              fill="none"
              rx={13}
              ry={4}
              stroke={hardware.outline}
            />
            <text
              fill={hardware.text}
              fontSize={9}
              textAnchor="middle"
              x={x + 13}
              y={78}
            >
              {Math.round(usage)}%
            </text>
          </g>
        );
      })}
    </Faceplate>
  );
};

// A machine inside another one: a screen in a dashed box.
export const Vm = ({
  equipment: { condition, parts }
}: Props): ReactElement => {
  const hasGauges =
    parts.cpu?.usage !== undefined || parts.memory?.usage !== undefined;

  return (
    <svg aria-hidden className="block h-auto w-full" viewBox="0 0 120 84">
      <rect
        className="stroke-text-secondary"
        fill="none"
        height={81}
        rx={6}
        strokeDasharray="5 4"
        width={117}
        x={1.5}
        y={1.5}
      />
      <rect fill={hardware.body} height={52} rx={4} width={84} x={18} y={9} />
      <rect
        data-testid="state-light"
        fill={conditionColors[condition]}
        height={4}
        rx={2}
        width={72}
        x={24}
        y={14}
      />
      {hasGauges ? (
        <g>
          <Gauge label="CPU" part={parts.cpu} width={72} x={24} y={20} />
          <Gauge label="MEM" part={parts.memory} width={72} x={24} y={40} />
        </g>
      ) : (
        <g
          fill="none"
          stroke={conditionColors[condition]}
          strokeLinecap="round"
          strokeWidth={3}
        >
          <path d="M53.6 32.6 a9 9 0 1 0 12.8 0" />
          <path d="M60 28 V38" />
        </g>
      )}
      <path d="M54 61 H66 L69 72 H51 Z" fill={hardware.empty} />
      <rect fill={hardware.empty} height={4} rx={2} width={40} x={40} y={71} />
    </svg>
  );
};
