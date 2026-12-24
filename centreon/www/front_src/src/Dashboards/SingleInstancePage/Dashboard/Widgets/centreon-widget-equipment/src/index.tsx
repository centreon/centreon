import type { ReactElement } from 'react';

import NoResources from '../../NoResources';
import { areResourcesFullfilled } from '../../utils';
import Equipment from './Equipment';
import type { WidgetProps } from './models';

const Widget = (props: WidgetProps): ReactElement => {
  if (!areResourcesFullfilled(props.panelData.resources)) {
    return <NoResources />;
  }

  return <Equipment {...props} />;
};

export default Widget;
