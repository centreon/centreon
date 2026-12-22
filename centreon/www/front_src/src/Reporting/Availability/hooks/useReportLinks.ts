import { useAtomValue } from 'jotai';
import { any, isNil } from 'ramda';

import type { Page } from '../../../Navigation/models';
import navigationAtom from '../../../Navigation/navigationAtoms';
import routeMap from '../../../reactRoutes/routeMap';
import { toQueryString } from '../api/endpoints';
import type { PeriodQuery, ReportType } from '../models';
import { toPeriodSearchParams } from '../Period/period';

const reportRoutes: Record<ReportType, string> = {
  host: routeMap.availabilityHosts,
  hostGroup: routeMap.availabilityHostGroups,
  service: routeMap.availabilityServices,
  serviceGroup: routeMap.availabilityServiceGroups
};

const hasPage =
  (url: string) =>
  (pages: Array<Page>): boolean =>
    any(
      (page) =>
        page.url === url ||
        hasPage(url)(page.children ?? []) ||
        hasPage(url)(page.groups ?? []),
      pages
    );

interface ReportLinks {
  // the report on these resources, over the period; null when the user may
  // not open reports of this type
  getLink: (
    type: ReportType,
    ids: Partial<Record<ReportType, number>>
  ) => string | null;
}

// Links between the reports, keeping their period: from a group to its
// members, from a host to its services and back.
export const useReportLinks = (period: PeriodQuery): ReportLinks => {
  const navigation = useAtomValue(navigationAtom);

  return {
    getLink: (type, ids) => {
      const url = reportRoutes[type];
      // the menu is loaded before any page shows
      if (!isNil(navigation) && !hasPage(url)(navigation.result)) {
        return null;
      }

      const parameters = [
        ...Object.entries(ids).map(([name, value]) => ({ name, value })),
        ...Object.entries(toPeriodSearchParams(period))
          .filter((entry): entry is [string, string] => entry[1] !== null)
          .map(([name, value]) => ({ name, value }))
      ];

      return `${url}?${toQueryString(parameters)}`;
    }
  };
};
