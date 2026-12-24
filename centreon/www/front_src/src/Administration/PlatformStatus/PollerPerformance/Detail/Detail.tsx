import BackIcon from '@mui/icons-material/ArrowBack';
import { Typography } from '@mui/material';

import { Button } from '@centreon/ui/components';

import { type ReactElement, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import type { useBrokerStatistics } from '../../BrokerStatistics/hooks/useBrokerStatistics';
import BrokerStatistics from '../../BrokerStatistics/Statistics';
import {
  labelPollerNotFound,
  labelVersion
} from '../../BrokerStatistics/translatedLabels';
import Message from '../../components/Message';
import type { useEngineStatistics } from '../../EngineStatistics/hooks/useEngineStatistics';
import PeriodPicker from '../../EngineStatistics/Period/PeriodPicker';
import type { usePeriod } from '../../EngineStatistics/Period/usePeriod';
import EngineStatistics from '../../EngineStatistics/Statistics';
import { useFormat } from '../../hooks/useFormat';
import { unescaped } from '../../unescaped';
import PollerStateChip from '../components/PollerStateChip';
import { getDataFlowOf } from '../health';
import BrokerMap from '../Map/BrokerMap';
import type { PollerPerformance } from '../models';
import {
  labelAllPollers,
  labelBrokerActivity,
  labelEngineActivity,
  labelStartedOn
} from '../translatedLabels';

interface Props {
  broker: ReturnType<typeof useBrokerStatistics>;
  close: () => void;
  engine: ReturnType<typeof useEngineStatistics>;
  performance: PollerPerformance;
  periodState: ReturnType<typeof usePeriod>;
  pollerId: number;
}

// All that is known of a poller, in the order the data goes: its engine, then
// its brokers.
const Detail = ({
  broker,
  close,
  engine,
  performance,
  periodState,
  pollerId
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { toDate } = useFormat();
  const { period, zoom, ...picker } = periodState;
  const poller = performance.pollers.find(({ id }) => id === pollerId);
  const dataFlow = useMemo(
    () => getDataFlowOf(performance, pollerId),
    [performance, pollerId]
  );

  return (
    <>
      <div className="flex flex-wrap items-center gap-3">
        <Button
          icon={<BackIcon />}
          iconVariant="start"
          onClick={close}
          size="small"
          variant="ghost"
        >
          {t(labelAllPollers)}
        </Button>
        {poller && (
          <>
            <Typography component="h2" variant="h5">
              {poller.name}
            </Typography>
            <PollerStateChip state={poller.state} />
            {poller.version && (
              <span className="text-sm text-text-secondary">
                {t(labelVersion, { ...unescaped, version: poller.version })}
              </span>
            )}
            {poller.startedAt && (
              <span className="text-sm text-text-secondary">
                {t(labelStartedOn, {
                  ...unescaped,
                  date: toDate(poller.startedAt)
                })}
              </span>
            )}
          </>
        )}
      </div>
      {poller ? (
        <>
          <BrokerMap {...dataFlow} pollers={performance.pollers} />
          <div className="flex flex-wrap items-center justify-between gap-4">
            <Typography component="h2" variant="h6">
              {t(labelEngineActivity)}
            </Typography>
            <PeriodPicker {...picker} />
          </div>
          <EngineStatistics {...engine} period={period} zoom={zoom} />
          <Typography component="h2" variant="h6">
            {t(labelBrokerActivity)}
          </Typography>
          <BrokerStatistics {...broker} />
        </>
      ) : (
        <Message isAlert message={t(labelPollerNotFound)} />
      )}
    </>
  );
};

export default Detail;
