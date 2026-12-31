import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import KeyFigure from '../../components/KeyFigure';
import { useFormat } from '../../hooks/useFormat';
import { unescaped } from '../../unescaped';
import type { EngineStatistics } from '../models';
import {
  labelAverageHostLatency,
  labelAverageServiceLatency,
  labelHostsCheckedIn5Minutes,
  labelSecondsShort,
  labelServicesCheckedIn5Minutes
} from '../translatedLabels';
import { getLastValue } from './getLastValue';

// How the engine did at the end of the period.
const Summary = ({
  statistics: { charts }
}: {
  statistics: EngineStatistics;
}): ReactElement => {
  const { t } = useTranslation();
  const { toNumber } = useFormat();

  const toCount = (value: number | null): string =>
    value === null ? '-' : toNumber(Math.round(value));
  const toSeconds = (value: number | null): string =>
    value === null
      ? '-'
      : t(labelSecondsShort, { ...unescaped, value: toNumber(value) });

  return (
    <dl className="m-0 grid grid-cols-2 gap-4 @3xl:grid-cols-4">
      <KeyFigure
        label={t(labelAverageHostLatency)}
        value={toSeconds(
          getLastValue({
            chart: 'host_check_latency',
            charts,
            metric: 'average'
          })
        )}
      />
      <KeyFigure
        label={t(labelAverageServiceLatency)}
        value={toSeconds(
          getLastValue({
            chart: 'service_check_latency',
            charts,
            metric: 'average'
          })
        )}
      />
      <KeyFigure
        label={t(labelHostsCheckedIn5Minutes)}
        value={toCount(
          getLastValue({
            chart: 'hosts_checked',
            charts,
            metric: 'last_5_minutes'
          })
        )}
      />
      <KeyFigure
        label={t(labelServicesCheckedIn5Minutes)}
        value={toCount(
          getLastValue({
            chart: 'services_checked',
            charts,
            metric: 'last_5_minutes'
          })
        )}
      />
    </dl>
  );
};

export default Summary;
