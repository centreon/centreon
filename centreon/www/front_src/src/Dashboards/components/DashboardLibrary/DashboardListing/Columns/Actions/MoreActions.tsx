// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import {
  DeleteOutline as DeleteIcon,
  ContentCopyOutlined as DuplicateIcon,
  SettingsOutlined as SettingsIcon
} from '@mui/icons-material';
import { Menu } from '@mui/material';

import { ActionsList, ActionsListActionDivider } from '@centreon/ui';

import { pipe } from 'ramda';
import { useTranslation } from 'react-i18next';

import { labelDelete, labelDuplicate } from '../../../../../translatedLabels';
import { labelEditProperties } from '../../translatedLabels';
import useActions from './useActions';

interface Props {
  anchor: HTMLElement | null;
  close: () => void;
  row;
}

const MoreActions = ({ close, anchor, row }: Props): JSX.Element => {
  const { t } = useTranslation();

  const { openDeleteModal, editDashboard, openDuplicateModal } =
    useActions(row);

  return (
    <Menu anchorEl={anchor} onClose={close} open={Boolean(anchor)}>
      <ActionsList
        actions={[
          {
            Icon: SettingsIcon,
            label: t(labelEditProperties),
            onClick: pipe(editDashboard, close)
          },
          ActionsListActionDivider.divider,
          {
            Icon: DuplicateIcon,
            label: t(labelDuplicate),
            onClick: pipe(openDuplicateModal, close)
          },
          ActionsListActionDivider.divider,
          {
            Icon: DeleteIcon,
            label: t(labelDelete),
            onClick: pipe(openDeleteModal, close),
            variant: 'error'
          }
        ]}
      />
    </Menu>
  );
};

export default MoreActions;
