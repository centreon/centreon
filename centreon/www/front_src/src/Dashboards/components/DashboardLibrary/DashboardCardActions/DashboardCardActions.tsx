import {
  DeleteOutline as DeleteIcon,
  ContentCopyOutlined as DuplicateIcon,
  MoreHorizOutlined as MoreIcon,
  SettingsOutlined as SettingsIcon,
  ShareOutlined as ShareIcon
} from '@mui/icons-material';
import { Menu } from '@mui/material';

import {
  ActionsList,
  ActionsListActionDivider,
  IconButton
} from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import { Dashboard } from '../../../api/models';
import {
  labelDelete,
  labelDuplicate,
  labelShareWithContacts
} from '../../../translatedLabels';
import FavoriteAction from '../DashboardListing/Actions/favoriteAction';
import {
  labelEditProperties,
  labelMoreActions
} from '../DashboardListing/translatedLabels';
import useDashboardCardActions from './useDashboardCardActions';

// Laid over the image of the tile.
const actionClassName = 'flex rounded-sm bg-background-paper p-0.5 shadow-md';

// Shown with the mouse over the tile or the keyboard inside it, and always on
// devices that cannot hover, such as touch screens.
const revealedClassName =
  'opacity-0 transition-opacity group-hover:opacity-100 group-has-focus-visible:opacity-100 [@media(hover:none)]:opacity-100';

interface Props {
  canEdit: boolean;
  dashboard: Dashboard;
  refetch?: () => void;
  isFetchingListing: boolean;
}

const DashboardCardActions = ({
  canEdit,
  dashboard,
  refetch,
  isFetchingListing
}: Props): JSX.Element => {
  const { t } = useTranslation();
  const {
    moreActionsOpen,
    openDeleteModal,
    openDuplicateModal,
    openEditAccessRightModal,
    openEditModal,
    openMoreActions,
    closeMoreActions
  } = useDashboardCardActions({ dashboard });

  const labels = {
    labelDelete: t(labelDelete),
    labelDuplicate: t(labelDuplicate),
    labelEditProperties: t(labelEditProperties),
    labelMoreActions: t(labelMoreActions),
    labelShareWithContacts: t(labelShareWithContacts)
  };

  return (
    <div className="flex gap-1">
      {canEdit && (
        <div
          className={`${actionClassName} gap-1 ${moreActionsOpen ? '' : revealedClassName}`}
        >
          <IconButton
            ariaLabel={labels.labelShareWithContacts}
            onClick={openEditAccessRightModal}
            title={labels.labelShareWithContacts}
          >
            <ShareIcon fontSize="small" />
          </IconButton>
          <IconButton
            ariaLabel={labels.labelMoreActions}
            onClick={openMoreActions}
            title={labels.labelMoreActions}
          >
            <MoreIcon fontSize="small" />
          </IconButton>
        </div>
      )}
      <div
        className={`${actionClassName} ${dashboard.isFavorite ? '' : revealedClassName}`}
      >
        <FavoriteAction
          dashboardId={dashboard.id as number}
          isFavorite={dashboard?.isFavorite as boolean}
          isFetching={isFetchingListing}
          refetch={refetch}
        />
      </div>
      <Menu
        anchorEl={moreActionsOpen}
        onClose={closeMoreActions}
        open={Boolean(moreActionsOpen)}
      >
        <ActionsList
          actions={[
            {
              Icon: SettingsIcon,
              label: labels.labelEditProperties,
              onClick: openEditModal
            },
            ActionsListActionDivider.divider,
            {
              Icon: DuplicateIcon,
              label: labels.labelDuplicate,
              onClick: openDuplicateModal
            },
            ActionsListActionDivider.divider,
            {
              Icon: DeleteIcon,
              label: labels.labelDelete,
              onClick: openDeleteModal,
              variant: 'error'
            }
          ]}
        />
      </Menu>
    </div>
  );
};

export default DashboardCardActions;
