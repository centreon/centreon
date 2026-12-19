import { useLocaleDateTimeFormat } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { StatusAvailability } from '../models';
import { statusLabels } from '../statusLabels';
import {
  labelAlerts,
  labelDuration,
  labelPercentage,
  labelPercentageOfKnownTime,
  labelStatus,
  labelTotal
} from '../translatedLabels';
import { formatPercentage } from './formatPercentage';
import StatusDot from './StatusDot';

interface Props {
  caption: string;
  statuses: Array<StatusAvailability>;
  totalAlerts: number;
}

// The figures of the legacy pages: per status, its time, its share of the
// period and of the known time, and its alerts.
const StatusTable = ({
  caption,
  statuses,
  totalAlerts
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { locale } = useAtomValue(userAtom);
  const { toHumanizedDuration } = useLocaleDateTimeFormat();
  const toPercentage = (value: number): string =>
    formatPercentage({ locale: locale ?? 'en', value });
  const totalDuration = statuses.reduce(
    (total, { duration }) => total + duration,
    0
  );

  return (
    <table className="w-full border-collapse text-sm">
      <caption className="sr-only">{caption}</caption>
      <thead>
        <tr className="border-0 border-b border-solid border-divider text-left text-text-secondary">
          <th className="py-2 font-medium" scope="col">
            {t(labelStatus)}
          </th>
          <th className="py-2 font-medium" scope="col">
            {t(labelDuration)}
          </th>
          <th className="py-2 text-right font-medium" scope="col">
            {t(labelPercentage)}
          </th>
          <th className="py-2 text-right font-medium" scope="col">
            {t(labelPercentageOfKnownTime)}
          </th>
          <th className="py-2 text-right font-medium" scope="col">
            {t(labelAlerts)}
          </th>
        </tr>
      </thead>
      <tbody>
        {statuses.map(
          ({ alerts, duration, percentage, percentageOfKnownTime, status }) => (
            <tr
              className="border-0 border-b border-solid border-divider"
              key={status}
            >
              <th className="py-2 text-left font-normal" scope="row">
                <span className="flex items-center gap-2">
                  <StatusDot status={status} />
                  {t(statusLabels[status])}
                </span>
              </th>
              <td className="py-2">
                {duration > 0 ? toHumanizedDuration(duration) : '-'}
              </td>
              <td className="py-2 text-right">{toPercentage(percentage)}</td>
              <td className="py-2 text-right">
                {percentageOfKnownTime === null
                  ? ''
                  : toPercentage(percentageOfKnownTime)}
              </td>
              <td className="py-2 text-right">{alerts ?? ''}</td>
            </tr>
          )
        )}
      </tbody>
      <tfoot>
        <tr className="font-medium">
          <th className="py-2 text-left" scope="row">
            {t(labelTotal)}
          </th>
          <td className="py-2">
            {totalDuration > 0 ? toHumanizedDuration(totalDuration) : '-'}
          </td>
          <td className="py-2" />
          <td className="py-2" />
          <td className="py-2 text-right">{totalAlerts}</td>
        </tr>
      </tfoot>
    </table>
  );
};

export default StatusTable;
