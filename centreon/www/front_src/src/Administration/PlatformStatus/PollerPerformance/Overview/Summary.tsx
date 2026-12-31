import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import {
  labelConnectionsDown,
  labelCountOutOfTotal,
  labelEventsInQueue
} from '../../BrokerStatistics/translatedLabels';
import KeyFigure from '../../components/KeyFigure';
import { useFormat } from '../../hooks/useFormat';
import { useRollingNumber } from '../../hooks/useRollingNumber';
import { getLinkFigures } from '../health';
import { useSeconds } from '../hooks/useSeconds';
import type { PollerPerformance } from '../models';
import {
  labelHighestServiceLatency,
  labelPollersRunning
} from '../translatedLabels';

// Whether the whole platform is fine, before looking at any poller.
const Summary = ({
  performance: { links, pollers }
}: {
  performance: PollerPerformance;
}): ReactElement => {
  const { t } = useTranslation();
  const { toNumber } = useFormat();
  const toSeconds = useSeconds();
  const { known, notEstablished, queuedEvents } = getLinkFigures(links);
  const running = pollers.filter(({ state }) => state === 'running').length;
  const latencies = pollers.flatMap(({ serviceCheckLatency }) =>
    serviceCheckLatency === null ? [] : [serviceCheckLatency]
  );
  const rolling = {
    latency: useRollingNumber(
      latencies.length === 0 ? null : Math.max(...latencies)
    ),
    notEstablished: useRollingNumber(notEstablished) ?? 0,
    queuedEvents: useRollingNumber(queuedEvents) ?? 0,
    running: useRollingNumber(running) ?? 0
  };

  return (
    <dl className="m-0 grid grid-cols-2 gap-4 @3xl:grid-cols-4">
      <KeyFigure
        isProblem={running < pollers.length}
        label={t(labelPollersRunning)}
        value={t(labelCountOutOfTotal, {
          total: pollers.length,
          value: Math.round(rolling.running)
        })}
      />
      <KeyFigure
        isProblem={notEstablished > 0}
        label={t(labelConnectionsDown)}
        value={
          known === 0
            ? '-'
            : t(labelCountOutOfTotal, {
                total: known,
                value: Math.round(rolling.notEstablished)
              })
        }
      />
      <KeyFigure
        label={t(labelEventsInQueue)}
        value={known === 0 ? '-' : toNumber(Math.round(rolling.queuedEvents))}
      />
      <KeyFigure
        label={t(labelHighestServiceLatency)}
        value={toSeconds(rolling.latency)}
      />
    </dl>
  );
};

export default Summary;
