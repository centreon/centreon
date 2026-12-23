import MoreHorizIcon from '@mui/icons-material/MoreHoriz';

import { IconButton } from '@centreon/ui';

import { type MouseEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { labelMoreActions } from '../../translatedLabels';
import MorePanelActions from './MorePanelActions';

interface Props {
  id: string;
}

// The "more actions" menu of a widget, shown in the floating overlay while the
// dashboard is edited, whether the widget has a title or not.
const PanelMoreActionsButton = ({ id }: Props): JSX.Element => {
  const { t } = useTranslation();
  const [moreActionsOpen, setMoreActionsOpen] = useState<HTMLElement | null>(
    null
  );

  const openMoreActions = (event: MouseEvent<HTMLElement>): void =>
    setMoreActionsOpen(event.currentTarget);
  const closeMoreActions = (): void => setMoreActionsOpen(null);

  return (
    <>
      <IconButton
        ariaLabel={t(labelMoreActions) as string}
        onClick={openMoreActions}
        title={t(labelMoreActions) as string}
      >
        <MoreHorizIcon fontSize="small" />
      </IconButton>
      <MorePanelActions
        anchor={moreActionsOpen}
        close={closeMoreActions}
        id={id}
      />
    </>
  );
};

export default PanelMoreActionsButton;
