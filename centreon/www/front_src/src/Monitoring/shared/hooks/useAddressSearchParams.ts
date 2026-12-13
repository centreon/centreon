import { useCallback, useContext, useMemo } from 'react';
import {
  UNSAFE_DataRouterStateContext as DataRouterStateContext,
  useLocation,
  useSearchParams
} from 'react-router';

type NextSearchParams =
  | URLSearchParams
  | ((current: URLSearchParams) => URLSearchParams);

// The query string of the address, and a setter replacing it.
//
// Not useSearchParams(): the application renders its pages through
// `<Routes location={pathname}>` (components/ReactRouter), so the location a
// page gets from the router has no query string. The router's own state still
// holds the address, and updates the page when it changes.
export const useAddressSearchParams = (): [
  URLSearchParams,
  (next: NextSearchParams) => void
] => {
  const routerState = useContext(DataRouterStateContext);
  const routeLocation = useLocation();
  // Outside a data router, the location of the routes is the address.
  const { search } = routerState?.location ?? routeLocation;
  const searchParams = useMemo(() => new URLSearchParams(search), [search]);

  // Only its navigation: the parameters it holds are the routes' ones.
  const [, setRouterSearchParams] = useSearchParams();

  const replaceSearchParams = useCallback(
    (next: NextSearchParams): void => {
      setRouterSearchParams(
        typeof next === 'function'
          ? next(new URLSearchParams(searchParams))
          : next,
        { replace: true }
      );
    },
    [searchParams, setRouterSearchParams]
  );

  return [searchParams, replaceSearchParams];
};
