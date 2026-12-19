import { useCallback, useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router';

import {
  buildHostGraphsUrl,
  type HostGraphsLink,
  parseHostGraphsLink
} from '../deepLink';
import type { Period } from '../period';

interface HostGraphsLinkState {
  /** Back from the trends view to every graph. */
  closeTrends: () => void;
  link: HostGraphsLink;
  /** Opens the trends view of a service's graph, as a new history entry so that the browser's Back returns. */
  openTrends: (serviceName: string) => void;
}

/**
 * The state of the graphs of a host kept in the URL, so that a link, a reload and the browser's Back and Forward all
 * show the same thing: the host, the period, and the graph opened in the trends view.
 *
 * ReactRouter renders pages with a location made of the pathname alone, and does not render them again when only the
 * query string changes: the link is read from window.location, then again on each popstate. The period follows
 * periodAtom, replacing the current entry rather than adding one per zoom.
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
  // Whether this page added the current trends entry: "Back" then goes back in history rather than adding an entry.
  const hasOpenedTrendsRef = useRef(false);

  useEffect(() => {
    const readLink = (): void =>
      setLink(parseHostGraphsLink(window.location.search));
    window.addEventListener('popstate', readLink);

    return (): void => window.removeEventListener('popstate', readLink);
  }, []);

  const { host, serviceName } = link;

  useEffect(() => {
    if (!host || !period) {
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

  const closeTrends = useCallback((): void => {
    if (hasOpenedTrendsRef.current) {
      // popstate then reads the link
      navigate(-1);

      return;
    }
    if (host) {
      navigate(buildHostGraphsUrl({ host, period }), { replace: true });
    }
    setLink((current) => ({ ...current, serviceName: null }));
  }, [host, period, navigate]);

  return { closeTrends, link, openTrends };
};

export default useHostGraphsLink;
