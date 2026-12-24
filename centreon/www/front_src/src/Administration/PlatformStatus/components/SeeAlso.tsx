import { Link } from '@mui/material';

import { userPermissionsAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';
import { Link as RouterLink } from 'react-router';

import { useIsPageAllowed } from '../../../Configuration/useIsPageAllowed';
import { pollerConfigurationPageNumber } from '../../../Header/Poller/getPollerPropsAdapter';
import routeMap from '../../../reactRoutes/routeMap';
import { labelBrokerStatistics } from '../BrokerStatistics/translatedLabels';
import { labelEngineStatistics } from '../EngineStatistics/translatedLabels';
import type { Poller } from '../models';
import { labelPollerPerformance } from '../PollerPerformance/translatedLabels';
import {
  labelPollerConfiguration,
  labelResourcesStatus,
  labelSeeAlso
} from '../translatedLabels';
import { getResourcesPath } from './getResourcesPath';

export type StatusPageName = 'broker' | 'engine' | 'performance';

interface Props {
  // the page the links are on
  current: StatusPageName;
  poller: Pick<Poller, 'id' | 'name'>;
}

// The same poller on the other pages, among those the user may open.
const SeeAlso = ({ current, poller }: Props): ReactElement | null => {
  const { t } = useTranslation();
  const permissions = useAtomValue(userPermissionsAtom);
  const { id } = poller;

  const pages = [
    {
      isShown:
        useIsPageAllowed(routeMap.pollerPerformance) &&
        current !== 'performance',
      label: labelPollerPerformance,
      path: `${routeMap.pollerPerformance}?poller=${id}${current === 'broker' ? '&tab=brokers' : ''}`
    },
    {
      isShown:
        useIsPageAllowed(routeMap.engineStatistics) && current !== 'engine',
      label: labelEngineStatistics,
      path: `${routeMap.engineStatistics}?poller=${id}`
    },
    {
      isShown:
        useIsPageAllowed(routeMap.brokerStatistics) && current !== 'broker',
      label: labelBrokerStatistics,
      path: `${routeMap.brokerStatistics}?poller=${id}`
    },
    {
      isShown: useIsPageAllowed(routeMap.resources),
      label: labelResourcesStatus,
      path: getResourcesPath(poller)
    },
    {
      isShown:
        useIsPageAllowed(pollerConfigurationPageNumber) &&
        !!permissions?.create_edit_poller_cfg,
      label: labelPollerConfiguration,
      // to read: a remote server refuses to change it
      path: `${routeMap.pollerList}&o=w&server_id=${id}`
    }
  ].filter(({ isShown }) => isShown);

  if (pages.length === 0) {
    return null;
  }

  return (
    <nav
      aria-label={t(labelSeeAlso)}
      className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm"
    >
      <span className="text-text-secondary">{t(labelSeeAlso)}</span>
      {pages.map(({ label, path }) => (
        <Link component={RouterLink} key={label} to={path} variant="body2">
          {t(label)}
        </Link>
      ))}
    </nav>
  );
};

export default SeeAlso;
