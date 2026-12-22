import { last, pluck, sum } from 'ramda';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useFormat } from '../hooks/useFormat';
import type { StatusAvailability } from '../models';
import { statusLabels } from '../statusLabels';
import { labelAvailability, labelStatusBreakdown } from '../translatedLabels';
import { getAvailability } from './getAvailability';
import { statusClasses } from './statusClasses';

const size = 100;
const width = 9;
const radius = (size - width) / 2;
// between two statuses, in percent of the ring
const gap = 0.8;
// a status that lasted shows, however short
const minLength = 1.6;

interface Arc extends Pick<StatusAvailability, 'percentage' | 'status'> {
  // in percent of the ring
  length: number;
  start: number;
}

// Each status starts where the previous one ends. The shortest ones are drawn
// longer than they are: the others make room for them.
const getArcs = (statuses: Array<StatusAvailability>): Array<Arc> => {
  const drawn = statuses
    .filter(({ percentage }) => percentage > 0)
    .map(({ percentage, status }) => ({
      length: Math.max(percentage, minLength),
      percentage,
      status
    }));
  const total = sum(pluck('length', drawn));

  return drawn.reduce<Array<Arc>>((arcs, arc) => {
    const previous = last(arcs);

    return [
      ...arcs,
      {
        ...arc,
        length: (arc.length / total) * 100,
        start: previous ? previous.start + previous.length : 0
      }
    ];
  }, []);
};

// The availability, in a ring of the share of the period of each status. The
// status table next to it holds the same figures as text.
const AvailabilityRing = ({
  statuses
}: {
  statuses: Array<StatusAvailability>;
}): ReactElement => {
  const { t } = useTranslation();
  const { toPercentage } = useFormat();
  const availability = getAvailability(statuses);
  const arcs = getArcs(statuses);

  return (
    <div className="relative h-52 w-52 shrink-0">
      <svg
        aria-label={t(labelStatusBreakdown)}
        className="-rotate-90"
        role="img"
        viewBox={`0 0 ${size} ${size}`}
      >
        {arcs.map(({ length, percentage, start, status }) => {
          const dash = arcs.length > 1 ? length - gap : 100;

          return (
            <circle
              className={statusClasses[status].stroke}
              cx={size / 2}
              cy={size / 2}
              fill="none"
              key={status}
              pathLength={100}
              r={radius}
              strokeDasharray={`${dash} ${100 - dash}`}
              strokeDashoffset={-start}
              strokeWidth={width}
            >
              <title>
                {`${t(statusLabels[status])} ${toPercentage(percentage)}`}
              </title>
            </circle>
          );
        })}
      </svg>
      <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
        <span className="text-3xl font-medium">
          {availability === null ? '-' : toPercentage(availability)}
        </span>
        <span className="text-sm text-text-secondary">
          {t(labelAvailability)}
        </span>
      </div>
    </div>
  );
};

export default AvailabilityRing;
