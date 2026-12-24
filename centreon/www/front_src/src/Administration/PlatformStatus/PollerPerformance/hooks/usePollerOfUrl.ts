import { useSearchParams } from 'react-router';

export const panelTabs = ['engine', 'brokers'] as const;

export type PanelTab = (typeof panelTabs)[number];

interface PollerOfUrl {
  close: () => void;
  // the page on this poller alone, instead of the panel
  isFullView: boolean;
  openFullView: (id: number) => void;
  // in the panel, on the tab already open unless one is given
  openPanel: (id: number, tab?: PanelTab) => void;
  // null when no poller is picked
  pollerId: number | null;
  selectTab: (tab: PanelTab) => void;
  tab: PanelTab;
}

// The poller to show the detail of, and how. The browser goes back from one to
// the other.
export const usePollerOfUrl = (): PollerOfUrl => {
  const [parameters, setParameters] = useSearchParams();
  const id = Number(parameters.get('poller'));
  const pollerId = Number.isInteger(id) && id > 0 ? id : null;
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
    openPanel: (newId, newTab = tab) => setParameters(toPanel(newId, newTab)),
    pollerId,
    selectTab: (newTab) => {
      if (pollerId !== null) {
        setParameters(toPanel(pollerId, newTab), { replace: true });
      }
    },
    tab
  };
};
