import { type ComponentColumnProps, ServiceIcon } from '@centreon/ui';

import type { ReactElement } from 'react';

import ResourceName from '../../Services/Columns/ResourceName';
import type { Icon } from '../models';

const Name = ({
  row,
  renderEllipsisTypography
}: ComponentColumnProps): ReactElement => (
  <ResourceName
    DefaultIcon={ServiceIcon}
    icon={row.icon as Icon | null | undefined}
    name={row.name as string}
    renderEllipsisTypography={renderEllipsisTypography}
  />
);

export default Name;
