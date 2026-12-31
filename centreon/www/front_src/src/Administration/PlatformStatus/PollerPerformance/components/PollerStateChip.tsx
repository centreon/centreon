import { SeverityCode, StatusChip } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelUnknown } from '../../BrokerStatistics/translatedLabels';
import type { PollerState } from '../models';
import { labelRunning, labelStopped } from '../translatedLabels';

const states: Record<
  PollerState,
  { label: string; severityCode: SeverityCode }
> = {
  running: { label: labelRunning, severityCode: SeverityCode.OK },
  stopped: { label: labelStopped, severityCode: SeverityCode.High },
  unknown: { label: labelUnknown, severityCode: SeverityCode.None }
};

const PollerStateChip = ({ state }: { state: PollerState }): ReactElement => {
  const { t } = useTranslation();
  const { label, severityCode } = states[state];

  return (
    <StatusChip label={t(label)} severityCode={severityCode} size="small" />
  );
};

export default PollerStateChip;
