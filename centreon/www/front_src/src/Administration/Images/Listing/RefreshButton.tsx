import RefreshIcon from '@mui/icons-material/Refresh';

import { IconButton } from '@centreon/ui';

import { useQueryClient } from '@tanstack/react-query';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelRefresh } from '../translatedLabels';

interface Props {
  // What the button loads again.
  queryKeys: Array<string>;
}

// Never disabled: disabling it during each load would take the keyboard focus
// away from it; a click during a load restarts it.
const RefreshButton = ({ queryKeys }: Props): ReactElement => {
  const { t } = useTranslation();
  const queryClient = useQueryClient();

  return (
    <IconButton
      ariaLabel={t(labelRefresh)}
      onClick={() =>
        queryKeys.forEach((queryKey) => {
          queryClient.invalidateQueries({ queryKey: [queryKey] });
        })
      }
      size="small"
      title={t(labelRefresh)}
    >
      <RefreshIcon fontSize="small" />
    </IconButton>
  );
};

export default RefreshButton;
