import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import HealthBanner from './Health/HealthBanner';
import type { Databases } from './models';
import History from './Partitions/History';
import BiggestTables from './Storage/BiggestTables';
import ServerCard from './Storage/ServerCard';
import StorageCard from './Storage/StorageCard';
import Summary from './Summary';
import { labelEstimates } from './translatedLabels';

interface Props {
  databases: Databases;
  // the days are told from then
  readAt: number;
}

// Whether something is wrong, then how much there is, then where it is.
const Status = ({ databases, readAt }: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <>
      <HealthBanner tables={databases.partitionedTables} />
      <Summary databases={databases} now={readAt} />
      <div className="grid grid-cols-1 items-stretch gap-4 @5xl:grid-cols-3">
        <div className="flex min-w-0 flex-col *:flex-1 @5xl:col-span-2">
          <StorageCard databases={databases} />
        </div>
        <div className="flex min-w-0 flex-col gap-4 *:flex-1">
          {databases.servers.map((server) => (
            <ServerCard key={server.roles.join()} server={server} />
          ))}
        </div>
      </div>
      <History now={readAt} tables={databases.partitionedTables} />
      <BiggestTables databases={databases.databases} />
      <p className="m-0 text-sm text-text-secondary">{t(labelEstimates)}</p>
    </>
  );
};

export default Status;
