import { useIsPageAllowed } from '../../Configuration/useIsPageAllowed';
import routeMap from '../../reactRoutes/routeMap';
import { labelAccessRules } from '../AccessGroups/translatedLabels';
import { labelActionAccess } from '../ActionAccesses/translatedLabels';
import { labelMenuAccess } from '../MenuAccesses/translatedLabels';
import { labelResourceAccess } from '../ResourceAccesses/translatedLabels';
import { labelOverview } from './translatedLabels';

// The pages about the access rules, among those the user may open.
export const useAccessNavbar = (): Array<{ label: string; link: string }> =>
  [
    {
      isShown: useIsPageAllowed(routeMap.accessOverview),
      label: labelOverview,
      link: routeMap.accessOverview
    },
    {
      isShown: useIsPageAllowed(routeMap.accessGroups),
      label: labelAccessRules,
      link: routeMap.accessGroups
    },
    {
      isShown: useIsPageAllowed(routeMap.menuAccesses),
      label: labelMenuAccess,
      link: routeMap.menuAccesses
    },
    {
      isShown: useIsPageAllowed(routeMap.resourceAccesses),
      label: labelResourceAccess,
      link: routeMap.resourceAccesses
    },
    {
      isShown: useIsPageAllowed(routeMap.actionAccesses),
      label: labelActionAccess,
      link: routeMap.actionAccesses
    }
  ]
    .filter(({ isShown }) => isShown)
    .map(({ label, link }) => ({ label, link }));
