import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { hostsEndpoint } from '../api/endpoints';
import MembersListing from '../Members/MembersListing';
import ResourceReport from '../Report/ResourceReport';
import AverageMember from '../Summary/AverageMember';
import {
  labelAverageService,
  labelAverageServiceOf
} from '../translatedLabels';

// The availability of a host, and of each of its services.
const HostsPage = (): ReactElement => {
  const { t } = useTranslation();

  return (
    <ResourceReport collectionEndpoint={hostsEndpoint} type="host">
      {({ services }, endpoint) => (
        <>
          {services && (
            <AverageMember
              description={t(labelAverageServiceOf, { count: services.count })}
              members={services}
              title={t(labelAverageService)}
            />
          )}
          <MembersListing endpoint={`${endpoint}/services`} type="service" />
        </>
      )}
    </ResourceReport>
  );
};

export default HostsPage;
