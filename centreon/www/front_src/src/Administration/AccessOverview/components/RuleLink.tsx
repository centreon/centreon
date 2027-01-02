import { Link } from '@mui/material';

import type { ReactElement, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link as RouterLink } from 'react-router';

import { useIsPageAllowed } from '../../../Configuration/useIsPageAllowed';
import routeMap from '../../../reactRoutes/routeMap';
import type { Rule } from '../models';
import { labelOpenRule } from '../translatedLabels';
import { unescaped } from '../unescaped';

interface Props {
  children: ReactNode;
  rule: Pick<Rule, 'id' | 'name'>;
}

// To its form, when the page of the rules is in the menu.
const RuleLink = ({ children, rule }: Props): ReactElement => {
  const { t } = useTranslation();
  const isShown = useIsPageAllowed(routeMap.accessGroups);

  if (!isShown) {
    return <>{children}</>;
  }

  return (
    <Link
      aria-label={t(labelOpenRule, { name: rule.name, ...unescaped })}
      component={RouterLink}
      to={`${routeMap.accessGroups}?id=${rule.id}&mode=edit`}
      underline="hover"
      variant="inherit"
    >
      {children}
    </Link>
  );
};

export default RuleLink;
