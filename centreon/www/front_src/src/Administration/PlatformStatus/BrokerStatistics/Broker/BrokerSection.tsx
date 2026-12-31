import { Alert, Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useFormat } from '../../hooks/useFormat';
import { unescaped } from '../../unescaped';
import type { Broker, Failure } from '../models';
import {
  labelBrokerCollectionDisabled,
  labelBrokerNotCollected,
  labelBrokerNotPublished,
  labelBrokerNotRenewed,
  labelBrokerOutdated,
  labelBrokerUnreadable,
  labelNoConnection,
  labelUpdatedOn,
  labelVersion
} from '../translatedLabels';
import Connections from './Connections';
import Modules from './Modules';

interface Props {
  broker: Broker;
  // whether something still renews the statistics
  isRenewed: boolean;
}

const failures: Record<
  Failure,
  { label: string; severity: 'error' | 'info' | 'warning' }
> = {
  not_collected: { label: labelBrokerNotCollected, severity: 'info' },
  not_published: { label: labelBrokerNotPublished, severity: 'error' },
  unreadable: { label: labelBrokerUnreadable, severity: 'warning' }
};

const BrokerSection = ({ broker, isRenewed }: Props): ReactElement => {
  const { t } = useTranslation();
  const { toDate } = useFormat();
  const { endpoints, failure, isOutdated, measuredAt, modules, name, version } =
    broker;

  const renderContent = (): ReactElement => {
    if (failure !== null) {
      const { label, severity } = failures[failure];
      const isCollectionOff = failure === 'not_collected' && !isRenewed;

      return (
        <Alert severity={severity} variant="outlined">
          {t(isCollectionOff ? labelBrokerCollectionDisabled : label)}
        </Alert>
      );
    }

    return (
      <>
        {isOutdated && (
          <Alert severity="warning" variant="outlined">
            {t(isRenewed ? labelBrokerOutdated : labelBrokerNotRenewed)}
          </Alert>
        )}
        {endpoints.length > 0 ? (
          <Connections endpoints={endpoints} />
        ) : (
          <p className="m-0 text-sm text-text-secondary">
            {t(labelNoConnection)}
          </p>
        )}
        {modules.length > 0 && <Modules modules={modules} />}
      </>
    );
  };

  return (
    <section
      aria-label={name}
      className="flex flex-col gap-3 rounded-lg border border-solid border-divider bg-background-paper p-4"
    >
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <div className="flex flex-wrap items-baseline gap-3">
          <Typography component="h2" variant="h6">
            {name}
          </Typography>
          {version && (
            <span className="text-sm text-text-secondary">
              {t(labelVersion, { ...unescaped, version })}
            </span>
          )}
        </div>
        {measuredAt && (
          <span className="text-sm text-text-secondary">
            {t(labelUpdatedOn, { ...unescaped, date: toDate(measuredAt) })}
          </span>
        )}
      </div>
      {renderContent()}
    </section>
  );
};

export default BrokerSection;
