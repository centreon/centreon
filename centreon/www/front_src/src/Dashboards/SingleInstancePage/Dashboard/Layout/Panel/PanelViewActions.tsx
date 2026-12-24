import DvrIcon from '@mui/icons-material/Dvr';
import { IconButton as MuiIconButton } from '@mui/material';

import { Tooltip } from '@centreon/ui/components';

import type { ReactNode } from 'react';

import ExpandableButton from './ExpandableButton';
import type { ExpandableData } from './models';
import useResourceStatusLink from './useResourceStatusLink';

interface Props {
  children?: ReactNode;
  changeViewMode: () => void;
  expandableData?: ExpandableData;
  hasTitle: boolean;
  linkToResourceStatus?: string;
  pageType?: string | null;
}

// The reading actions of a widget. The title of the widget is the link to
// Resources Status: an icon stands in for it on the widgets without a title.
const PanelViewActions = ({
  children,
  changeViewMode,
  expandableData,
  hasTitle,
  linkToResourceStatus,
  pageType
}: Props): JSX.Element => {
  const { href, label } = useResourceStatusLink({
    linkToResourceStatus,
    pageType
  });

  return (
    <>
      {!hasTitle && href && (
        <Tooltip followCursor={false} label={label}>
          <MuiIconButton
            aria-label={label}
            className="p-0.5"
            color="primary"
            component="a"
            data-testid={label}
            href={href}
            onClick={changeViewMode}
            rel="noopener noreferrer"
            target="_blank"
          >
            <DvrIcon fontSize="small" />
          </MuiIconButton>
        </Tooltip>
      )}
      <ExpandableButton expandableData={expandableData} />
      {children}
    </>
  );
};

export default PanelViewActions;
