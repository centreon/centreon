import { Typography } from '@mui/material';

import { useFormikContext } from 'formik';
import { equals } from 'ramda';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { type AgentConfigurationForm, AgentType } from '../models';
import {
  labelWarningEncryptionLevelCMA,
  labelWarningEncryptionLevelTelegraf
} from '../translatedLabels';

const EncryptionLevelWarning = (): ReactElement => {
  const { t } = useTranslation();

  const { values } = useFormikContext<AgentConfigurationForm>();

  const label = equals(values.type?.id, AgentType.Telegraf)
    ? labelWarningEncryptionLevelTelegraf
    : labelWarningEncryptionLevelCMA;

  return (
    <div className="rounded-sm bg-warning-main/30 p-3">
      <Typography>{t(label)}</Typography>
    </div>
  );
};

export default EncryptionLevelWarning;
