// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { Theme } from '@mui/material';

import { useFullscreen } from '@centreon/ui';
import { ThemeMode } from '@centreon/ui-context';

import { equals } from 'ramda';
import { useRef } from 'react';
import { makeStyles } from 'tss-react/mui';

import Breadcrumbs from '../BreadcrumbTrail';
import FederatedComponent from '../components/FederatedComponents';
import Poller from './Poller';
import HostStatusCounter from './Resources/Host';
import ServiceStatusCounter from './Resources/Service';
import UserMenu from './UserMenu';

export const isDarkMode = (theme: Theme): boolean =>
  equals(theme.palette.mode, ThemeMode.dark);

export const headerHeight = 6;

const useStyles = makeStyles()((theme) => ({
  breadcrumbItem: {
    flex: 'initial',
    marginRight: 0
  },
  divider: {
    backgroundColor: theme.palette.divider,
    height: theme.spacing(3),
    marginRight: theme.spacing(2),
    width: '1px',
    [theme.breakpoints.down(960)]: {
      marginRight: theme.spacing(1.5)
    }
  },
  item: {
    '&:empty, &:last-of-type': {
      marginRight: 0
    },
    flex: 'initial',
    marginRight: theme.spacing(2),

    [theme.breakpoints.down(960)]: {
      marginRight: theme.spacing(1.5)
    }
  },
  leftContainer: {
    alignItems: 'center',
    display: 'flex'
  },
  rigthContainer: {
    alignItems: 'center',
    display: 'flex',
    marginLeft: 'auto'
  }
}));

const Header = (): JSX.Element => {
  const { classes } = useStyles();
  const headerRef = useRef<HTMLElement>(null);

  const { isFullscreenActivated } = useFullscreen();

  return (
    <header
      className={`z-[1200] max-h-12 min-h-12 items-center border-b border-divider bg-background-paper px-6 py-2 ${isFullscreenActivated ? 'hidden' : 'flex'}`}
      ref={headerRef}
    >
      <div className={classes.leftContainer}>
        <div className={classes.item}>
          <Poller />
        </div>

        <div className={classes.item}>
          <ServiceStatusCounter />
        </div>

        <div className={classes.item}>
          <HostStatusCounter />
        </div>

        <div className={classes.item}>
          <FederatedComponent path="/bam/header/topCounter" />
        </div>
      </div>

      <div className={classes.rigthContainer}>
        {/* MON-200619: breadcrumb lives on the right side of the top banner.
            Confirm final placement with product/design before merging. */}
        <div className={classes.breadcrumbItem}>
          <Breadcrumbs />
        </div>

        <div className={classes.divider} />

        <div className={classes.platformName}>
          <FederatedComponent path="/it-edition-extensions/header/platformName" />
        </div>
        <UserMenu headerRef={headerRef} />
      </div>
    </header>
  );
};

export default Header;
