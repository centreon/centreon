import { Link } from '@mui/material';

import type { ComponentColumnProps } from '@centreon/ui';

import type { ReactElement } from 'react';
import { Link as RouterLink } from 'react-router';

import type { NamedEntity } from '../models';
import { getServiceTemplateSearch } from '../utils';

const Template = ({ row }: ComponentColumnProps): ReactElement | null => {
  const template = row.template as NamedEntity | null | undefined;

  if (!template) {
    return null;
  }

  return (
    <Link
      component={RouterLink}
      // Stable Pendo hook: keep it independent of the labels.
      data-testid={`service-template-link_${template.id}`}
      // Only the link navigates: the rest of the cell opens the row.
      onClick={(event): void => event.stopPropagation()}
      // Search-only link: ConfigurationBase opens the parent from the deep link.
      to={{ search: getServiceTemplateSearch(template.id) }}
      underline="hover"
      variant="body2"
    >
      {template.name}
    </Link>
  );
};

export default Template;
