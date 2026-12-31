import { useTranslation } from 'react-i18next';

import { labelSecondsShort } from '../../EngineStatistics/translatedLabels';
import { useFormat } from '../../hooks/useFormat';
import { unescaped } from '../../unescaped';

// A duration to read, a dash when it is not measured.
export const useSeconds = (): ((value: number | null) => string) => {
  const { t } = useTranslation();
  const { toNumber } = useFormat();

  return (value) =>
    value === null
      ? '-'
      : t(labelSecondsShort, { ...unescaped, value: toNumber(value) });
};
