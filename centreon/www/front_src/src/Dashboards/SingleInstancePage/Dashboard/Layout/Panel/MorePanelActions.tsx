import ContentCopyIcon from '@mui/icons-material/ContentCopyOutlined';
import DeleteIcon from '@mui/icons-material/DeleteOutline';
import EditIcon from '@mui/icons-material/EditOutlined';
import { Menu } from '@mui/material';

import { ActionsList, ActionsListActionDivider } from '@centreon/ui';

import { useAtomValue, useSetAtom } from 'jotai';
import { equals } from 'ramda';
import { useTranslation } from 'react-i18next';

import useWidgetForm from '../../AddEditWidget/useWidgetModal';
import {
  dashboardAtom,
  duplicatePanelDerivedAtom,
  widgetToDeleteAtom
} from '../../atoms';
import {
  labelDeleteWidget,
  labelDuplicate,
  labelEditWidget
} from '../../translatedLabels';

interface Props {
  anchor: HTMLElement | null;
  close: () => void;
  id: string;
}

const MorePanelActions = ({ anchor, close, id }: Props): JSX.Element => {
  const { t } = useTranslation();

  const dashboard = useAtomValue(dashboardAtom);
  const duplicatePanel = useSetAtom(duplicatePanelDerivedAtom);
  const setWidgetToDelete = useSetAtom(widgetToDeleteAtom);

  const { openModal } = useWidgetForm();

  const panel = dashboard.layout.find(({ i }) => equals(i, id));

  const edit = (): void => {
    openModal(panel || null);
    close();
  };

  const duplicate = (): void => {
    duplicatePanel(id);
    close();
  };

  const openDeleteModal = (): void => {
    setWidgetToDelete({ id, name: panel?.options?.name });
    close();
  };

  return (
    <Menu anchorEl={anchor} onClose={close} open={Boolean(anchor)}>
      <ActionsList
        actions={[
          {
            Icon: EditIcon,
            label: t(labelEditWidget),
            onClick: edit
          },
          ActionsListActionDivider.divider,
          {
            Icon: ContentCopyIcon,
            label: t(labelDuplicate),
            onClick: duplicate
          },
          ActionsListActionDivider.divider,
          {
            Icon: DeleteIcon,
            label: t(labelDeleteWidget),
            onClick: openDeleteModal,
            variant: 'error'
          }
        ]}
      />
    </Menu>
  );
};

export default MorePanelActions;
