import VisibilityOutlinedIcon from '@mui/icons-material/VisibilityOutlined';

import { IconButton } from '@centreon/ui';

import { useAtomValue } from 'jotai';
import { equals } from 'ramda';
import { useTranslation } from 'react-i18next';

import useWidgetModal from '../../AddEditWidget/useWidgetModal';
import { dashboardAtom } from '../../atoms';
import { labelViewProperties } from '../../translatedLabels';

interface Props {
  id: string;
}

// Opens the properties of a widget, read-only outside of edition.
const PanelPropertiesButton = ({ id }: Props): JSX.Element => {
  const { t } = useTranslation();
  const dashboard = useAtomValue(dashboardAtom);
  const { openModal } = useWidgetModal();

  const viewProperties = (): void =>
    openModal(dashboard.layout.find(({ i }) => equals(i, id)) ?? null);

  return (
    <IconButton
      ariaLabel={t(labelViewProperties)}
      onClick={viewProperties}
      title={t(labelViewProperties)}
    >
      <VisibilityOutlinedIcon fontSize="small" />
    </IconButton>
  );
};

export default PanelPropertiesButton;
