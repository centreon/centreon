import {
  type ComponentColumnProps,
  usePluralizedTranslation
} from '@centreon/ui';

import { isNil } from 'ramda';
import type { ReactElement } from 'react';

import type { AgentConfigurationListing, PollerRow } from '../models';
import { labelPoller } from '../translatedLabels';

const Pollers = ({ row }: ComponentColumnProps): ReactElement => {
  const { pluralizedT } = usePluralizedTranslation();

  const { name, pollers } = row as Partial<AgentConfigurationListing> &
    Partial<PollerRow>;

  if (isNil(pollers)) {
    return <div className="pl-6">{name}</div>;
  }

  return (
    <div>
      {`${pollers.length} ${pluralizedT({ count: pollers.length, label: labelPoller.toLowerCase() })}`}
    </div>
  );
};

export default Pollers;
