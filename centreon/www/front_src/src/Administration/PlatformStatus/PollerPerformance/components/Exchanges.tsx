import { Link, Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import StateChip from '../../BrokerStatistics/Broker/StateChip';
import {
  labelEventsInQueue,
  labelEventsPerSecond,
  labelState
} from '../../BrokerStatistics/translatedLabels';
import { useFormat } from '../../hooks/useFormat';
import { labelPoller } from '../../translatedLabels';
import { getExchanges } from '../exchanges';
import type { PollerPerformance } from '../models';
import {
  labelDirection,
  labelExchanges,
  labelReceivesFrom,
  labelSendsTo
} from '../translatedLabels';

interface Props {
  performance: PollerPerformance;
  pollerId: number;
  selectPoller: (id: number) => void;
}

const columns = [
  { isNumber: false, label: labelDirection },
  { isNumber: false, label: labelPoller },
  { isNumber: false, label: labelState },
  { isNumber: true, label: labelEventsPerSecond },
  { isNumber: true, label: labelEventsInQueue }
];

// The pollers a poller sends its data to or gets some from, each one click away.
const Exchanges = ({
  performance,
  pollerId,
  selectPoller
}: Props): ReactElement | null => {
  const { t } = useTranslation();
  const { toNumber } = useFormat();
  const exchanges = getExchanges(performance, pollerId);
  const toFigure = (value: number | null): string =>
    value === null ? '-' : toNumber(value);

  if (exchanges.length === 0) {
    return null;
  }

  return (
    <section
      aria-label={t(labelExchanges)}
      className="flex flex-col gap-2 rounded-lg border border-solid border-divider bg-background-paper p-4"
    >
      <Typography component="h3" variant="h6">
        {t(labelExchanges)}
      </Typography>
      <div className="max-h-80 overflow-auto">
        <table className="w-full border-collapse text-sm">
          <thead>
            <tr>
              {columns.map(({ isNumber, label }) => (
                <th
                  className={`py-2 pr-4 align-bottom font-medium text-text-secondary ${isNumber ? 'text-right' : 'text-left'}`}
                  key={label}
                  scope="col"
                >
                  {t(label)}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {exchanges.map(({ isSent, link, poller }) => (
              <tr
                className="border-0 border-t border-solid border-divider"
                key={`${link.source}-${link.target}-${link.name}`}
              >
                <td className="py-2 pr-4">
                  {t(isSent ? labelSendsTo : labelReceivesFrom)}
                </td>
                <th className="py-2 pr-4 text-left font-normal" scope="row">
                  <Link
                    component="button"
                    onClick={() => selectPoller(poller.id)}
                    type="button"
                    variant="body2"
                  >
                    {poller.name}
                  </Link>
                </th>
                <td className="py-2 pr-4">
                  <StateChip state={link.state} />
                </td>
                <td className="py-2 pr-4 text-right tabular-nums">
                  {toFigure(link.eventsPerSecond)}
                </td>
                <td className="py-2 pr-4 text-right tabular-nums">
                  {toFigure(link.queuedEvents)}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </section>
  );
};

export default Exchanges;
