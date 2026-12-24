import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import {
  labelConnectionsDown,
  labelCountOutOfTotal,
  labelEventsInQueue
} from '../../BrokerStatistics/translatedLabels';
import KeyFigure from '../../components/KeyFigure';
import { useFormat } from '../../hooks/useFormat';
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

  return (
    <dl className="m-0 grid grid-cols-2 gap-4 @3xl:grid-cols-4">
      <KeyFigure
        isProblem={running < pollers.length}
        label={t(labelPollersRunning)}
        value={t(labelCountOutOfTotal, {
          total: pollers.length,
          value: running
        })}
      />
      <KeyFigure
        isProblem={notEstablished > 0}
        label={t(labelConnectionsDown)}
        value={
          known === 0
            ? '-'
            : t(labelCountOutOfTotal, { total: known, value: notEstablished })
        }
      />
      <KeyFigure
        label={t(labelEventsInQueue)}
        value={known === 0 ? '-' : toNumber(queuedEvents)}
      />
      <KeyFigure
        label={t(labelHighestServiceLatency)}
        value={toSeconds(
          latencies.length === 0 ? null : Math.max(...latencies)
        )}
      />
    </dl>
  );
};

export default Summary;
