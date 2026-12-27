import { useSearchParams } from 'react-router';

export const panelTabs = ['engine', 'brokers'] as const;

export type PanelTab = (typeof panelTabs)[number];

interface PollerOfUrl {
  close: () => void;
  // of the group open, null when none is
  destination: string | null;
  // the page on this poller alone, instead of the panel
  isFullView: boolean;
  openFullView: (id: number) => void;
  // the pollers that send to the same place, see `getDestinations`
  openGroup: (destination: string) => void;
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
  const [parameters, setSearchParams] = useSearchParams();
  const setParameters = (
    newParameters: Record<string, string>,
    // what is already open adds nothing to go back to
    replace = new URLSearchParams(newParameters).toString() ===
      parameters.toString()
  ): void => setSearchParams(newParameters, { replace });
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
    destination: pollerId === null ? parameters.get('sendsTo') : null,
    isFullView: pollerId !== null && parameters.get('view') === 'full',
    openFullView: (newId) =>
      setParameters({ poller: String(newId), view: 'full' }),
    openGroup: (newDestination) => setParameters({ sendsTo: newDestination }),
    openPanel: (newId, newTab = tab) => setParameters(toPanel(newId, newTab)),
    pollerId,
    selectTab: (newTab) => {
      if (pollerId !== null) {
        setParameters(toPanel(pollerId, newTab), true);
      }
    },
    tab
  };
};
