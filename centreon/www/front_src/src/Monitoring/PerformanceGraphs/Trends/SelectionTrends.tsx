import { useAtom, useAtomValue, useSetAtom } from 'jotai';
import { type ReactElement, useCallback } from 'react';

import {
  displayAtom,
  isTrendsViewAtom,
  selectedMetricsAtom,
  showThresholdsAtom
} from '../atoms';
import ThresholdsSwitch from '../Chart/ThresholdsSwitch';
import useChartTitle from '../Chart/useChartTitle';
import TrendsView from './TrendsView';

/** "Analyze trends" over the selection of the page, with its display. */
const SelectionTrends = (): ReactElement => {
  const selectedMetrics = useAtomValue(selectedMetricsAtom);
  const display = useAtomValue(displayAtom);
  const [showThresholds, setShowThresholds] = useAtom(showThresholdsAtom);
  const setIsTrendsView = useSetAtom(isTrendsViewAtom);
  const title = useChartTitle();

  const back = useCallback(
    (): void => setIsTrendsView(false),
    [setIsTrendsView]
  );

  return (
    <TrendsView
      actions={
        <ThresholdsSwitch
          checked={showThresholds}
          onChange={setShowThresholds}
        />
      }
      display={display}
      isPageSelection
      metrics={selectedMetrics}
      onBack={back}
      title={title}
    />
  );
};

export default SelectionTrends;
