import RefreshIcon from '@mui/icons-material/Refresh';

import { IconButton } from '@centreon/ui';

import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';

import { labelRefresh } from '../translatedLabels';

interface Props {
  queryKey: string;
}

// Never disabled: the polls would otherwise disable it every few seconds and
// take the keyboard focus away from it; a click during a load restarts it.
const RefreshButton = ({ queryKey }: Props): JSX.Element => {
  const { t } = useTranslation();
  const queryClient = useQueryClient();

  return (
    <IconButton
      ariaLabel={t(labelRefresh)}
      onClick={() => queryClient.invalidateQueries({ queryKey: [queryKey] })}
      size="small"
      title={t(labelRefresh)}
    >
      <RefreshIcon fontSize="small" />
    </IconButton>
  );
};

export default RefreshButton;
