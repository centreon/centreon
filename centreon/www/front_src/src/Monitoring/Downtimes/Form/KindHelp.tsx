import { useLocaleDateTimeFormat } from '@centreon/ui';

import { useFormikContext } from 'formik';
import { useTranslation } from 'react-i18next';

import type { DowntimeFormValues } from '../models';
import {
  labelFixedDescription,
  labelFixedHelp,
  labelFlexibleHelp
} from '../translatedLabels';
import { getWindowSeconds } from '../utils';

// What the kind of downtime picked does to alerts and notifications.
const KindHelp = (): JSX.Element => {
  const { t } = useTranslation();
  const { toHumanizedDuration } = useLocaleDateTimeFormat();
  const { values } = useFormikContext<DowntimeFormValues>();

  const windowSeconds = getWindowSeconds(values.startTime, values.endTime);

  const getHelp = (): string => {
    if (values.kind === 'flexible') {
      return t(labelFlexibleHelp);
    }

    return windowSeconds > 0
      ? t(labelFixedHelp, { duration: toHumanizedDuration(windowSeconds) })
      : t(labelFixedDescription);
  };

  return <p className="m-0 text-sm text-text-secondary">{getHelp()}</p>;
};

export default KindHelp;
