import { describe, expect, it } from '@rstest/core';

import { labelBrokerNotRenewed } from '../../BrokerStatistics/translatedLabels';
import type { MapNode } from '../models';
import { labelBrokerNotEnabled } from '../translatedLabels';
import { getNotice } from './getNotice';

const node: MapNode = {
  failure: null,
  id: 'broker-1',
  isOutdated: false,
  kind: 'broker',
  name: 'central-broker',
  pollerId: 1
};

describe('getNotice', () => {
  it('tells why the state of the links is not known', () => {
    expect(getNotice(node)).toBeNull();
    expect(getNotice({ ...node, isOutdated: true })).toBe(
      labelBrokerNotRenewed
    );
    expect(getNotice({ ...node, failure: 'not_enabled' })).toBe(
      labelBrokerNotEnabled
    );
  });
});
