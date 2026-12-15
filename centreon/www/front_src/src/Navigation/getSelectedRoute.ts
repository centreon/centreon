import { isNil } from 'ramda';

import {
  getRoutesFromHierarchy,
  type RouteHierarchy
} from '../components/NavigationMenu';

const legacyPath = '/main.php';

const getPageParameter = (search: string): string | null =>
  new URLSearchParams(search).get('p');

const isLegacyRoute = (route: string): boolean =>
  route.startsWith(`${legacyPath}?`);

const getLegacyParameters = (route: string): URLSearchParams =>
  new URLSearchParams(route.slice(legacyPath.length));

// How many of the route parameters besides the page are in the location,
// or -1 when one of them differs: it is another entry of the same page.
const countMatchingParameters = (
  route: string,
  location: URLSearchParams
): number => {
  const parameters = [...getLegacyParameters(route).entries()].filter(
    ([name]) => name !== 'p'
  );

  return parameters.every(([name, value]) => location.get(name) === value)
    ? parameters.length
    : -1;
};

interface Props {
  pathname: string;
  routes: Array<RouteHierarchy>;
  search: string;
}

/**
 * Finds the menu route matching the current location:
 * - legacy pages (`/main.php?p=…`) by their topology page number; among the
 *   entries of the same page, the one whose other parameters are all in the
 *   location (`&o=svc`), the most specific first,
 * - React pages by path, the longest one prefixing the location otherwise
 *   (a dashboard highlights the dashboards library).
 */
export const getSelectedRoute = ({
  pathname,
  routes,
  search
}: Props): string | undefined => {
  const menuRoutes = getRoutesFromHierarchy(routes);

  if (pathname.endsWith(legacyPath)) {
    const page = getPageParameter(search);

    if (isNil(page)) {
      return undefined;
    }

    const location = new URLSearchParams(search);
    const pageRoutes = menuRoutes.filter(
      (route) =>
        isLegacyRoute(route) && getLegacyParameters(route).get('p') === page
    );
    const [bestRoute] = pageRoutes
      .map((route) => ({
        matchCount: countMatchingParameters(route, location),
        route
      }))
      .filter(({ matchCount }) => matchCount >= 0)
      .sort((a, b) => b.matchCount - a.matchCount);

    return bestRoute?.route ?? pageRoutes[0];
  }

  const reactRoutes = menuRoutes.filter((route) => !isLegacyRoute(route));

  return (
    reactRoutes.find((route) => route === pathname) ??
    reactRoutes
      .filter((route) => pathname.startsWith(`${route}/`))
      .sort((a, b) => b.length - a.length)[0]
  );
};
