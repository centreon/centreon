import { Typography } from '@mui/material';

import { useDeepCompare } from '@centreon/ui';
import { Tooltip } from '@centreon/ui/components';

import { useAtomValue } from 'jotai';
import { equals } from 'ramda';
import { useMemo } from 'react';

import { dashboardAtom } from '../../atoms';
import useResourceStatusLink from './useResourceStatusLink';

interface PanelHeaderProps {
  changeViewMode?: () => void;
  id: string;
  linkToResourceStatus?: string;
  pageType?: string | null;
}

// Title strip of a titled widget. The refresh indicator, the menu and the
// drag handle live in the floating overlay shared with titleless widgets. The
// title opens the resources of the widget when it is given their link.
const PanelHeader = ({
  changeViewMode,
  id,
  linkToResourceStatus,
  pageType
}: PanelHeaderProps): JSX.Element | null => {
  const { href, label } = useResourceStatusLink({
    linkToResourceStatus,
    pageType
  });

  const dashboard = useAtomValue(dashboardAtom);

  const panel = useMemo(
    () => dashboard.layout.find((dashbordPanel) => equals(dashbordPanel.i, id)),
    useDeepCompare([dashboard.layout])
  );

  const title = panel?.options?.name || '';

  return (
    <div className="flex h-9 items-center pt-1">
      <div className="w-[45%]">
        <Tooltip
          followCursor={false}
          label={
            href ? (
              <>
                <div>{title}</div>
                <div>{label}</div>
              </>
            ) : (
              title
            )
          }
          placement="top"
        >
          <Typography className="truncate font-medium text-sm">
            {href ? (
              <a
                className="text-inherit no-underline hover:underline focus-visible:underline"
                data-testid={label}
                href={href}
                onClick={changeViewMode}
                rel="noopener noreferrer"
                target="_blank"
              >
                {title}
              </a>
            ) : (
              title
            )}
          </Typography>
        </Tooltip>
      </div>
    </div>
  );
};

export default PanelHeader;
