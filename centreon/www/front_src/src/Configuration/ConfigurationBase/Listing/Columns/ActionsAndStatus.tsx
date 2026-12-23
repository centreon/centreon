import type { ComponentColumnProps } from '@centreon/ui';

import type { JSX } from 'react';

import { Actions } from './Actions';
import Status from './Status/Status';

const ActionsAndStatus = (props: ComponentColumnProps): JSX.Element => (
  <div className="flex items-center">
    <Actions {...props} />
    <Status {...props} />
  </div>
);

export default ActionsAndStatus;
