import { Link, Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import {
  labelConnectionsDown,
  labelCountOutOfTotal,
  labelEventsInQueue,
  labelState
} from '../../BrokerStatistics/translatedLabels';
import {
  labelAverageHostLatency,
  labelAverageServiceLatency
} from '../../EngineStatistics/translatedLabels';
import { useFormat } from '../../hooks/useFormat';
import { labelPoller } from '../../translatedLabels';
import PollerStateChip from '../components/PollerStateChip';
import { getLinkFigures, getSentLinks, hasProblem } from '../health';
import { useSeconds } from '../hooks/useSeconds';
import type { PollerPerformance } from '../models';
import {
  labelLastAlive,
  labelPollers,
  labelThisServer
} from '../translatedLabels';

interface Props {
  performance: PollerPerformance;
  selectPoller: (id: number) => void;
  selectedPollerId: number | null;
}

const columns = [
  { isNumber: false, label: labelPoller },
  { isNumber: false, label: labelState },
  { isNumber: true, label: labelLastAlive },
  { isNumber: true, label: labelAverageHostLatency },
  { isNumber: true, label: labelAverageServiceLatency },
  { isNumber: true, label: labelConnectionsDown },
  { isNumber: true, label: labelEventsInQueue }
];

// Every poller, those with a problem first.
const PollersTable = ({
  performance,
  selectPoller,
  selectedPollerId
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { toDate, toNumber } = useFormat();
  const toSeconds = useSeconds();

  const pollers = performance.pollers
    .map((poller) => ({
      figures: getLinkFigures(getSentLinks(performance, poller.id)),
      isProblem: hasProblem(performance, poller),
      poller
    }))
    .sort(
      (first, second) =>
        Number(second.isProblem) - Number(first.isProblem) ||
        first.poller.name.localeCompare(second.poller.name)
    );

  return (
    <section
      aria-label={t(labelPollers)}
      className="flex flex-col gap-2 rounded-lg border border-solid border-divider bg-background-paper p-4"
    >
      <Typography component="h2" variant="h6">
        {t(labelPollers)}
      </Typography>
      <div className="overflow-x-auto">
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
            {pollers.map(({ figures, isProblem, poller }) => (
              <tr
                aria-current={poller.id === selectedPollerId || undefined}
                className={`border-0 border-t border-solid border-divider hover:bg-background-widget ${poller.id === selectedPollerId ? 'bg-background-widget' : ''}`}
                key={poller.id}
              >
                <th
                  className={`border-0 border-l-4 border-solid py-2 pr-4 pl-3 text-left font-normal ${isProblem ? 'border-l-error-main' : 'border-l-transparent'}`}
                  scope="row"
                >
                  <div className="flex flex-col items-start">
                    <Link
                      component="button"
                      onClick={() => selectPoller(poller.id)}
                      type="button"
                      variant="body2"
                    >
                      {poller.name}
                    </Link>
                    {(poller.version || poller.isLocal) && (
                      <span className="flex gap-2 text-xs text-text-secondary">
                        {poller.version && <span>{poller.version}</span>}
                        {poller.isLocal && <span>{t(labelThisServer)}</span>}
                      </span>
                    )}
                  </div>
                </th>
                <td className="py-2 pr-4">
                  <PollerStateChip state={poller.state} />
                </td>
                <td className="whitespace-nowrap py-2 pr-4 text-right tabular-nums">
                  {toDate(poller.lastAliveAt)}
                </td>
                <td className="py-2 pr-4 text-right tabular-nums">
                  {toSeconds(poller.hostCheckLatency)}
                </td>
                <td className="py-2 pr-4 text-right tabular-nums">
                  {toSeconds(poller.serviceCheckLatency)}
                </td>
                <td className="py-2 pr-4 text-right tabular-nums">
                  {figures.known === 0
                    ? '-'
                    : t(labelCountOutOfTotal, {
                        total: figures.known,
                        value: figures.notEstablished
                      })}
                </td>
                <td className="py-2 pr-4 text-right tabular-nums">
                  {figures.known === 0 ? '-' : toNumber(figures.queuedEvents)}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </section>
  );
};

export default PollersTable;
