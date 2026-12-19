import ZoomOutIcon from '@mui/icons-material/ZoomOut';

import { Button } from '@centreon/ui/components';

import { useAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { hostGraphsShowThresholdsAtom } from '../atoms';
import ThresholdsSwitch from '../Chart/ThresholdsSwitch';
import PeriodSelector from '../PeriodSelector';
import type { Period } from '../period';
import { labelResetZoom } from '../translatedLabels';
import ColumnsToggle from './ColumnsToggle';

interface Props {
  /** Back to the period before zooming; absent when the period is not a zoom. */
  onResetZoom?: () => void;
  period: Period;
}

/** Above the graphs of a host: their shared period, the thresholds and the columns. */
const HostGraphsToolbar = ({ onResetZoom, period }: Props): ReactElement => {
  const { t } = useTranslation();
  const [showThresholds, setShowThresholds] = useAtom(
    hostGraphsShowThresholdsAtom
  );

  return (
    <div className="flex flex-wrap items-center justify-between gap-2">
      <div className="flex flex-wrap items-center gap-2">
        <PeriodSelector period={period} />
        {onResetZoom && (
          <Button
            icon={<ZoomOutIcon />}
            iconVariant="start"
            onClick={onResetZoom}
            size="small"
            variant="ghost"
          >
            {t(labelResetZoom)}
          </Button>
        )}
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <ThresholdsSwitch
          checked={showThresholds}
          onChange={setShowThresholds}
        />
        <ColumnsToggle />
      </div>
    </div>
  );
};

export default HostGraphsToolbar;
