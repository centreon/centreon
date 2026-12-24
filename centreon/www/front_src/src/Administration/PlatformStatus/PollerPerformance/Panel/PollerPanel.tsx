import OpenIcon from '@mui/icons-material/OpenInFull';
import { useTheme } from '@mui/material';

import { Panel } from '@centreon/ui';
import { Button, Tabs } from '@centreon/ui/components';

import { type ReactElement, useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';

import type { useBrokerStatistics } from '../../BrokerStatistics/hooks/useBrokerStatistics';
import BrokerStatistics from '../../BrokerStatistics/Statistics';
import { labelPollerNotFound } from '../../BrokerStatistics/translatedLabels';
import Message from '../../components/Message';
import SeeAlso from '../../components/SeeAlso';
import type { useEngineStatistics } from '../../EngineStatistics/hooks/useEngineStatistics';
import type { ChartName } from '../../EngineStatistics/models';
import PeriodPicker from '../../EngineStatistics/Period/PeriodPicker';
import type { usePeriod } from '../../EngineStatistics/Period/usePeriod';
import EngineStatistics from '../../EngineStatistics/Statistics';
import { labelPoller } from '../../translatedLabels';
import Exchanges from '../components/Exchanges';
import PollerHeading from '../components/PollerHeading';
import { type PanelTab, panelTabs } from '../hooks/usePollerOfUrl';
import type { PollerPerformance } from '../models';
import {
  labelBrokerActivity,
  labelClose,
  labelEngineActivity,
  labelOpenFullView
} from '../translatedLabels';
import { minPanelWidth } from './usePanelWidth';

interface Props {
  broker: ReturnType<typeof useBrokerStatistics>;
  close: () => void;
  engine: ReturnType<typeof useEngineStatistics>;
  openFullView: (id: number) => void;
  performance: PollerPerformance;
  periodState: ReturnType<typeof usePeriod>;
  pollerId: number;
  resize: (width: number) => void;
  selectPoller: (id: number) => void;
  selectTab: (tab: PanelTab) => void;
  tab: PanelTab;
  width: number;
}

const tabLabels: Record<PanelTab, string> = {
  brokers: labelBrokerActivity,
  engine: labelEngineActivity
};

// what tells first that an engine does not keep up
const mainCharts: Array<ChartName> = [
  'host_check_latency',
  'service_check_latency',
  'hosts_checked',
  'services_checked'
];

// The main figures of a poller, beside the map it was picked on.
const PollerPanel = ({
  broker,
  close,
  engine,
  openFullView,
  performance,
  periodState,
  pollerId,
  resize,
  selectPoller,
  selectTab,
  tab,
  width
}: Props): ReactElement => {
  const { t } = useTranslation();
  const theme = useTheme();
  const panel = useRef<HTMLElement>(null);
  const opener = useRef<Element | null>(null);
  const { period, zoom, ...picker } = periodState;
  const poller = performance.pollers.find(({ id }) => id === pollerId);

  // To the panel each time a poller is picked out of it.
  useEffect(() => {
    const active = document.activeElement;
    if (panel.current?.contains(active)) {
      return;
    }
    // the body when what was picked, in the panel, is gone
    if (active !== document.body) {
      opener.current = active;
    }
    panel.current?.focus();
  }, [pollerId]);

  // Back to what opened it.
  useEffect(
    () => () => {
      if (opener.current instanceof HTMLElement) {
        opener.current.focus();
      }
    },
    []
  );

  useEffect(() => {
    const element = panel.current;
    const closeOnEscape = (event: KeyboardEvent): void => {
      if (event.key === 'Escape' && !event.defaultPrevented) {
        close();
      }
    };
    element?.addEventListener('keydown', closeOnEscape);

    return () => element?.removeEventListener('keydown', closeOnEscape);
  }, [close]);

  const renderTab = (): ReactElement =>
    tab === 'engine' ? (
      <>
        <PeriodPicker {...picker} />
        <EngineStatistics
          {...engine}
          period={period}
          shownCharts={mainCharts}
          zoom={zoom}
        />
      </>
    ) : (
      <>
        <Exchanges
          performance={performance}
          pollerId={pollerId}
          selectPoller={selectPoller}
        />
        <BrokerStatistics {...broker} />
      </>
    );

  return (
    <aside
      aria-label={poller?.name ?? t(labelPoller)}
      className="absolute inset-y-0 right-0 z-10 text-text-primary outline-none"
      ref={panel}
      tabIndex={-1}
    >
      <Panel
        className="shadow-lg"
        header={
          poller ? (
            <div className="flex flex-wrap items-center justify-between gap-2 pl-3">
              <PollerHeading poller={poller} />
              <Button
                icon={<OpenIcon />}
                iconVariant="start"
                onClick={() => openFullView(poller.id)}
                size="small"
                variant="secondary"
              >
                {t(labelOpenFullView)}
              </Button>
            </div>
          ) : (
            <span />
          )
        }
        headerBackgroundColor={theme.palette.background.default}
        labelClose={t(labelClose)}
        minWidth={Math.min(minPanelWidth, width)}
        onClose={close}
        onResize={resize}
        selectedTab={
          <div className="@container flex flex-col gap-4 p-5">
            {poller ? (
              <>
                <SeeAlso current="performance" poller={poller} />
                <Tabs
                  defaultTab={tab}
                  onChange={(newTab) => selectTab(newTab as PanelTab)}
                  selectedTab={tab}
                  tabs={panelTabs.map((value) => ({
                    label: t(tabLabels[value]),
                    value
                  }))}
                >
                  {panelTabs.map((value) => (
                    <Tabs.TabPanel key={value} value={value}>
                      {value === tab ? (
                        <div className="flex flex-col gap-4">{renderTab()}</div>
                      ) : (
                        <span />
                      )}
                    </Tabs.TabPanel>
                  ))}
                </Tabs>
              </>
            ) : (
              <Message isAlert message={t(labelPollerNotFound)} />
            )}
          </div>
        }
        width={width}
      />
    </aside>
  );
};

export default PollerPanel;
