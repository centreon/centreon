import RefreshIcon from '@mui/icons-material/Refresh';

import { IconButton } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import { labelRefresh } from '../../translatedLabels';
import useRefreshWidget from './useRefreshWidget';

interface Props {
  id: string;
  name?: string;
  path?: string;
  setRefreshCount?: (id: string) => void;
}

const PanelRefreshButton = ({
  id,
  name,
  path,
  setRefreshCount
}: Props): JSX.Element | null => {
  const { t } = useTranslation();
  const { canRefresh, isFetching, isWebPageWidget, refresh } = useRefreshWidget(
    { id, name, path, setRefreshCount }
  );

  if (!canRefresh) {
    return null;
  }

  return (
    <IconButton
      ariaLabel={t(labelRefresh)}
      dataTestid={`${id}_refresh`}
      disabled={!isWebPageWidget && isFetching}
      onClick={refresh}
      title={t(labelRefresh)}
    >
      <RefreshIcon fontSize="small" />
    </IconButton>
  );
};

export default PanelRefreshButton;
