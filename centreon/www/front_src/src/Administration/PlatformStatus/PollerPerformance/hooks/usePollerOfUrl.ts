import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router';

export const panelTabs = ['engine', 'brokers'] as const;

export type PanelTab = (typeof panelTabs)[number];

interface PollerOfUrl {
  close: () => void;
  // the page on this poller alone, instead of the panel
  isFullView: boolean;
  openFullView: (id: number) => void;
  // the pollers that send to this one, 0 when it is not known
  openGroup: (parentId: number) => void;
  // in the panel, on the tab already open unless one is given
  openPanel: (id: number, tab?: PanelTab) => void;
  // null when no group is open
  parentId: number | null;
  // null when no poller is picked
  pollerId: number | null;
  selectTab: (tab: PanelTab) => void;
  tab: PanelTab;
}

// The poller to show the detail of, and how. The browser goes back from one to
// the other. Read from the window: the app gives its pages a location without
// its query, so `useSearchParams` is always empty.
export const usePollerOfUrl = (): PollerOfUrl => {
  const navigate = useNavigate();
  const [search, setSearch] = useState(window.location.search);

  useEffect(() => {
    const readSearch = (): void => setSearch(window.location.search);
    window.addEventListener('popstate', readSearch);

    return () => window.removeEventListener('popstate', readSearch);
  }, []);

  const parameters = new URLSearchParams(search);
  const setParameters = (
    newParameters: Record<string, string>,
    options?: { replace: boolean }
  ): void => {
    const newSearch = new URLSearchParams(newParameters).toString();
    navigate({ search: newSearch }, options);
    setSearch(newSearch);
  };
  const id = Number(parameters.get('poller'));
  const pollerId = Number.isInteger(id) && id > 0 ? id : null;
  const sendsTo = parameters.get('sendsTo') ?? '';
  const tab =
    panelTabs.find((name) => name === parameters.get('tab')) ?? 'engine';

  const toPanel = (
    newId: number,
    newTab: PanelTab
  ): Record<string, string> => ({
    poller: String(newId),
    ...(newTab === 'engine' ? {} : { tab: newTab })
  });

  return {
    close: () => setParameters({}),
    isFullView: pollerId !== null && parameters.get('view') === 'full',
    openFullView: (newId) =>
      setParameters({ poller: String(newId), view: 'full' }),
    openGroup: (newParentId) => setParameters({ sendsTo: String(newParentId) }),
    openPanel: (newId, newTab = tab) => setParameters(toPanel(newId, newTab)),
    parentId:
      pollerId === null && /^\d+$/.test(sendsTo) ? Number(sendsTo) : null,
    pollerId,
    selectTab: (newTab) => {
      if (pollerId !== null) {
        setParameters(toPanel(pollerId, newTab), { replace: true });
      }
    },
    tab
  };
};
