import { isNil } from 'ramda';

const keepAliveEndpoint =
  './api/internal.php?object=centreon_keepalive&action=keepAlive';

// With the page the user is on, for Administration > Sessions to show it: a
// React page has no server-side load that would record it.
export const getKeepAliveEndpoint = (page?: string): string =>
  isNil(page)
    ? keepAliveEndpoint
    : `${keepAliveEndpoint}&page=${encodeURIComponent(page)}`;

interface Props {
  pathname: string;
  // The topology page of each React route of the menu, as useNavigation
  // builds it.
  reactRoutes?: Record<string, string>;
}

// The topology page of the React page at this location, as the menu selects
// it: the route itself, or the longest one prefixing the location (a
// dashboard is under the dashboards library). Undefined on a legacy page,
// which records its page itself, and on a page outside the menu.
export const getTopologyPage = ({
  pathname,
  reactRoutes
}: Props): string | undefined => {
  if (isNil(reactRoutes)) {
    return undefined;
  }

  if (!isNil(reactRoutes[pathname])) {
    return reactRoutes[pathname];
  }

  const [route] = Object.keys(reactRoutes)
    .filter((candidate) => pathname.startsWith(`${candidate}/`))
    .sort((a, b) => b.length - a.length);

  return isNil(route) ? undefined : reactRoutes[route];
};
