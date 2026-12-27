import BackIcon from '@mui/icons-material/ArrowBack';
import { Typography } from '@mui/material';

import { Button } from '@centreon/ui/components';

import { type ReactElement, useEffect, useMemo, useRef } from 'react';
import { useTranslation } from 'react-i18next';

import type { useBrokerStatistics } from '../../BrokerStatistics/hooks/useBrokerStatistics';
import BrokerStatistics from '../../BrokerStatistics/Statistics';
import { labelPollerNotFound } from '../../BrokerStatistics/translatedLabels';
import Message from '../../components/Message';
import SeeAlso from '../../components/SeeAlso';
import type { useEngineStatistics } from '../../EngineStatistics/hooks/useEngineStatistics';
import PeriodPicker from '../../EngineStatistics/Period/PeriodPicker';
import type { usePeriod } from '../../EngineStatistics/Period/usePeriod';
import EngineStatistics from '../../EngineStatistics/Statistics';
import Exchanges from '../components/Exchanges';
import PollerHeading from '../components/PollerHeading';
import { getDataFlowOf } from '../health';
import BrokerMap from '../Map/BrokerMap';
import type { PollerPerformance } from '../models';
import {
  labelAllPollers,
  labelBrokerActivity,
  labelEngineActivity
} from '../translatedLabels';

interface Props {
  broker: ReturnType<typeof useBrokerStatistics>;
  close: () => void;
  engine: ReturnType<typeof useEngineStatistics>;
  openGroup: (destination: string) => void;
  performance: PollerPerformance;
  periodState: ReturnType<typeof usePeriod>;
  pollerId: number;
  selectPoller: (id: number) => void;
}

// All that is known of a poller, in the order the data goes: its engine, then
// its brokers.
const Detail = ({
  broker,
  close,
  engine,
  openGroup,
  performance,
  periodState,
  pollerId,
  selectPoller
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { period, zoom, ...picker } = periodState;
  const poller = performance.pollers.find(({ id }) => id === pollerId);
  const dataFlow = useMemo(
    () => getDataFlowOf(performance, pollerId),
    [performance, pollerId]
  );

  const top = useRef<HTMLDivElement>(null);

  // the page may have been scrolled down to pick the poller
  useEffect(() => {
    top.current?.focus();
  }, [pollerId]);

  return (
    <>
      <div
        className="flex flex-wrap items-center gap-3 outline-none"
        ref={top}
        tabIndex={-1}
      >
        <Button
          icon={<BackIcon />}
          iconVariant="start"
          onClick={close}
          size="small"
          variant="ghost"
        >
          {t(labelAllPollers)}
        </Button>
        {poller && <PollerHeading poller={poller} />}
      </div>
      {poller ? (
        <>
          <SeeAlso current="performance" poller={poller} />
          <BrokerMap
            {...dataFlow}
            detailedPollerId={pollerId}
            openGroup={openGroup}
            pollers={performance.pollers}
            selectPoller={selectPoller}
          />
          <Exchanges
            performance={performance}
            pollerId={pollerId}
            selectPoller={selectPoller}
          />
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
