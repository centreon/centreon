import { useCallback, useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router';

import {
  buildHostGraphsUrl,
  type HostGraphsLink,
  hostGraphsPath,
  parseHostGraphsLink
} from '../deepLink';
import type { Period } from '../period';

/** Whether the URL is still the one of this page, which a popstate leaving it is not. */
const isOnHostGraphs = (): boolean =>
  window.location.pathname.endsWith(hostGraphsPath);

interface HostGraphsLinkState {
  /** Back from the trends view to every graph. */
  closeTrends: () => void;
  /** Leaves the service of the link out of the URL, when it names no graph of the host. */
  forgetService: () => void;
  link: HostGraphsLink;
  /** Opens the trends view of a service's graph, as a new history entry so that the browser's Back returns. */
  openTrends: (serviceName: string) => void;
}

/**
 * Keeps the host, the given period and the trends opened in the URL, for links, reloads and Back. The router does not
 * render again when only the query string changes: the link is read from window.location, and again on each popstate.
 */
const useHostGraphsLink = ({
  period
}: {
  /** The period to keep in the URL; null until the page has settled it. */
  period: Period | null;
}): HostGraphsLinkState => {
  const navigate = useNavigate();
  const [link, setLink] = useState(() =>
    parseHostGraphsLink(window.location.search)
  );
  // whether this page pushed a trends entry since it was mounted: "Back" then goes back in history; otherwise, as on
  // the entry the page was opened or reloaded on, it replaces the entry rather than leaving the page
  const hasOpenedTrendsRef = useRef(false);

  useEffect(() => {
    // a popstate to another page is for the router: reading its query string here would show this page without a
    // host until it unmounts, and the period kept below would overwrite the entry of the other page
    const readLink = (): void => {
      if (isOnHostGraphs()) {
        setLink(parseHostGraphsLink(window.location.search));
      }
    };
    window.addEventListener('popstate', readLink);

    return (): void => window.removeEventListener('popstate', readLink);
  }, []);

  const { host, serviceName } = link;

  useEffect(() => {
    if (!host || !period || !isOnHostGraphs()) {
      return;
    }
    navigate(buildHostGraphsUrl({ host, period, serviceName }), {
      replace: true
    });
  }, [host, period, serviceName, navigate]);

  const openTrends = useCallback(
    (name: string): void => {
      if (!host) {
        return;
      }
      hasOpenedTrendsRef.current = true;
      navigate(buildHostGraphsUrl({ host, period, serviceName: name }));
      setLink((current) => ({ ...current, serviceName: name }));
    },
    [host, period, navigate]
  );

  const forgetService = useCallback((): void => {
    if (host) {
      navigate(buildHostGraphsUrl({ host, period }), { replace: true });
    }
    setLink((current) => ({ ...current, serviceName: null }));
  }, [host, period, navigate]);

  const closeTrends = useCallback((): void => {
    if (hasOpenedTrendsRef.current) {
      // popstate then reads the link
      navigate(-1);

      return;
    }
    forgetService();
  }, [forgetService, navigate]);

  return { closeTrends, forgetService, link, openTrends };
};

export default useHostGraphsLink;
