import type { ReactElement } from 'react';

import NoResources from '../../NoResources';
import { areResourcesFullfilled } from '../../utils';
import ClusterStatus from './ClusterStatus';
import type { WidgetProps } from './models';

const Widget = (props: WidgetProps): ReactElement => {
  if (!areResourcesFullfilled(props.panelData.resources)) {
    return <NoResources />;
  }

  return <ClusterStatus {...props} />;
};

export default Widget;
