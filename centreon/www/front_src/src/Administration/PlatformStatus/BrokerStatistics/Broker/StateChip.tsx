import { SeverityCode, StatusChip } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { ConnectionState } from '../models';
import {
  labelBlocked,
  labelConnected,
  labelConnecting,
  labelDisconnected,
  labelListening,
  labelSleeping,
  labelUnknown
} from '../translatedLabels';

const states: Record<
  ConnectionState,
  { label: string; severityCode: SeverityCode }
> = {
  blocked: { label: labelBlocked, severityCode: SeverityCode.Medium },
  connected: { label: labelConnected, severityCode: SeverityCode.OK },
  connecting: { label: labelConnecting, severityCode: SeverityCode.Medium },
  disconnected: { label: labelDisconnected, severityCode: SeverityCode.High },
  listening: { label: labelListening, severityCode: SeverityCode.OK },
  sleeping: { label: labelSleeping, severityCode: SeverityCode.Medium },
  unknown: { label: labelUnknown, severityCode: SeverityCode.None }
};

const StateChip = ({ state }: { state: ConnectionState }): ReactElement => {
  const { t } = useTranslation();
  const { label, severityCode } = states[state];

  return (
    <StatusChip label={t(label)} severityCode={severityCode} size="small" />
  );
};

export default StateChip;
