import ListIcon from '@mui/icons-material/FormatListBulleted';
import CardsIcon from '@mui/icons-material/GridViewOutlined';

import { IconButton, Tooltip } from '@centreon/ui/components';

import { useAtom } from 'jotai';
import { equals } from 'ramda';
import { useTranslation } from 'react-i18next';

import { viewModeAtom } from '../atom';
import { ViewMode as ViewModeType } from '../models';
import {
  labelCardsView,
  labelDisplayMode,
  labelListView
} from '../translatedLabels';

const modes = [
  { Icon: CardsIcon, label: labelCardsView, mode: ViewModeType.Cards },
  { Icon: ListIcon, label: labelListView, mode: ViewModeType.List }
];

// Two toggle buttons in a labelled fieldset, as the display view of Resources
// Status: the selected one is filled, and announced as pressed.
const ViewMode = (): JSX.Element => {
  const { t } = useTranslation();
  const [viewMode, setViewMode] = useAtom(viewModeAtom);

  return (
    <fieldset
      aria-label={t(labelDisplayMode)}
      className="m-0 min-w-0 border-0 flex items-center gap-1 p-0"
    >
      {modes.map(({ Icon, label, mode }) => {
        const isSelected = equals(mode, viewMode);

        return (
          <Tooltip followCursor={false} key={mode} label={t(label)}>
            <IconButton
              aria-label={t(label)}
              aria-pressed={isSelected}
              className={`size-6 rounded-sm p-0.5 ${
                isSelected
                  ? 'bg-primary-main text-primary-contrastText hover:bg-primary-dark'
                  : 'text-primary-main hover:bg-action-hover'
              }`}
              data-testid={t(label)}
              icon={<Icon fontSize="small" />}
              onClick={() => setViewMode(mode)}
              size="small"
            />
          </Tooltip>
        );
      })}
    </fieldset>
  );
};

export default ViewMode;
