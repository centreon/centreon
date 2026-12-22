import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useFormat } from '../hooks/useFormat';
import type { AvailabilityStatus, StatusAvailability } from '../models';
import {
  labelAlerts,
  labelDowntime,
  labelShareOfKnownTime,
  labelShareOfPeriod,
  labelUnavailableTime,
  labelUndetermined
} from '../translatedLabels';
import { getAvailability, getUnavailableDuration } from './getAvailability';
import KeyFigure from './KeyFigure';

// What an operator looks for next to the availability: how long the resource
// was unavailable, how often it alerted, and the time that does not count.
const KeyFigures = ({
  statuses,
  totalAlerts
}: {
  statuses: Array<StatusAvailability>;
  totalAlerts: number;
}): ReactElement => {
  const { t } = useTranslation();
  const { toNumber, toPercentage, toShortDuration } = useFormat();
  const availability = getAvailability(statuses);
  const shareOfPeriod = (status: AvailabilityStatus): string =>
    t(labelShareOfPeriod, {
      percentage: toPercentage(
        statuses.find((share) => share.status === status)?.percentage ?? 0
      )
    });
  const durationOf = (status: AvailabilityStatus): string =>
    toShortDuration(
      statuses.find((share) => share.status === status)?.duration ?? 0
    );

  return (
    <dl className="m-0 grid min-w-80 flex-1 grid-cols-2 gap-3">
      <KeyFigure
        detail={
          availability === null
            ? undefined
            : t(labelShareOfKnownTime, {
                percentage: toPercentage(100 - availability)
              })
        }
        label={t(labelUnavailableTime)}
        value={
          availability === null
            ? '-'
            : toShortDuration(getUnavailableDuration(statuses))
        }
      />
      <KeyFigure label={t(labelAlerts)} value={toNumber(totalAlerts)} />
      <KeyFigure
        detail={shareOfPeriod('downtime')}
        label={t(labelDowntime)}
        value={durationOf('downtime')}
      />
      <KeyFigure
        detail={shareOfPeriod('undetermined')}
        label={t(labelUndetermined)}
        value={durationOf('undetermined')}
      />
    </dl>
  );
};

export default KeyFigures;
