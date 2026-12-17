import RefreshIcon from '@mui/icons-material/Refresh';

import { IconButton } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useReloadQueries } from '../hooks/useReloadQueries';
import { labelRefresh } from '../translatedLabels';

interface Props {
  // What the button loads again.
  queryKeys: Array<string>;
}

// Never disabled: disabling it during each load would take the keyboard focus
// away from it; a click during a load restarts it.
const RefreshButton = ({ queryKeys }: Props): ReactElement => {
  const { t } = useTranslation();
  const reload = useReloadQueries(queryKeys);

  return (
    <IconButton
      ariaLabel={t(labelRefresh)}
      onClick={reload}
      size="small"
      title={t(labelRefresh)}
    >
      <RefreshIcon fontSize="small" />
    </IconButton>
  );
};

export default RefreshButton;
