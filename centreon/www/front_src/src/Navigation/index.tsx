import { useAtom, useAtomValue, useSetAtom } from 'jotai';
import { useEffect, useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useLocation, useNavigate } from 'react-router';

import { NavigationMenu } from '../components/NavigationMenu';
import routeMap from '../reactRoutes/routeMap';
import { adaptNavigation } from './adaptNavigation';
import { getSelectedRoute } from './getSelectedRoute';
import Logo from './Logo';
import navigationAtom, {
  isNavigationPopoverOpenAtom,
  isSidebarOpenAtom
} from './navigationAtoms';
import {
  labelCollapseMenu,
  labelExpandMenu,
  labelMainNavigation
} from './translatedLabels';

const Navigation = (): JSX.Element => {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const { pathname, search } = useLocation();

  const navigation = useAtomValue(navigationAtom);
  const [isOpen, setIsOpen] = useAtom(isSidebarOpenAtom);
  const setIsPopoverOpen = useSetAtom(isNavigationPopoverOpenAtom);

  const openAbout = (): void => {
    navigate(routeMap.about);
  };

  // The menu unmounts in full screen: a popover open at that time must not
  // keep blocking the Resource Status search options.
  useEffect(() => () => setIsPopoverOpen(false), [setIsPopoverOpen]);

  const routes = useMemo(
    () => adaptNavigation({ pages: navigation?.result, translate: t }),
    [navigation, t]
  );

  const selectedRoute = useMemo(
    () => getSelectedRoute({ pathname, routes, search }),
    [pathname, routes, search]
  );

  const labels = useMemo(
    () => ({
      collapse: t(labelCollapseMenu),
      expand: t(labelExpandMenu),
      navigation: t(labelMainNavigation)
    }),
    [t]
  );

  return (
    <NavigationMenu
      footer={
        // Where Pendo injects its product-led growth buttons. Hidden while
        // empty, so it takes no space when Pendo is not loaded.
        <div className="empty:hidden" data-plg-slot="navigation" />
      }
      header={
        <div className="flex h-12 shrink-0 items-center">
          <Logo isMiniLogo={!isOpen} onClick={openAbout} />
        </div>
      }
      isOpen={isOpen}
      LinkComponent={Link}
      labels={labels}
      onNavigate={navigate}
      onPopoverOpenChange={setIsPopoverOpen}
      onToggle={() => setIsOpen((currentIsOpen) => !currentIsOpen)}
      routes={routes}
      selectedRoute={selectedRoute}
    />
  );
};

export default Navigation;
