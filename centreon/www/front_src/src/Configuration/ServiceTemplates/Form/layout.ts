import type { TFunction } from 'i18next';

import { stackedColumns, twoColumnsFromWide } from '../../ResourceForm/grid';
import {
  getPlacedBlockIds as getLayoutBlockIds,
  type LayoutNode,
  type LayoutSection,
  type PlacedSection,
  placeBlocks as placeLayoutBlocks
} from '../../ResourceForm/layout';
import {
  labelAdvanced,
  labelGeneralInformation,
  labelMonitoringEngineSchedulingOptions,
  labelNotifications,
  labelRelations,
  labelServiceMonitoringProperties
} from '../translatedLabels';
import { type BlockId, type Blocks, serviceTemplateResource } from './sections';

// The one place that says where each block is shown, as in the design. Every
// block is placed exactly once (`layout.test.ts`). A section left without any
// input is not shown, so each section fills in its own `nodes` only.
export const layout: Array<LayoutSection> = [
  {
    label: labelGeneralInformation,
    nodes: ['basicInformation']
  },
  {
    label: labelServiceMonitoringProperties,
    nodes: []
  },
  {
    label: labelRelations,
    nodes: []
  },
  {
    label: labelMonitoringEngineSchedulingOptions,
    nodes: []
  },
  {
    // Absent on cloud, where no notification block is available. As the
    // service form: recipients on the left, when to notify on the right.
    label: labelNotifications,
    nodes: [
      {
        className: twoColumnsFromWide,
        columnSeparator: true,
        columns: [
          'notificationRecipients',
          {
            className: stackedColumns,
            columns: ['notifyOn', 'notificationDelays'],
            name: 'notifications-when'
          }
        ],
        name: 'notifications-layout'
      }
    ]
  },
  {
    label: labelAdvanced,
    nodes: []
  }
];

// Every block the layout places, as often as it places it.
export const getPlacedBlockIds = (
  nodes: Array<LayoutNode> = layout.flatMap((section) => section.nodes)
): Array<BlockId> => getLayoutBlockIds(nodes);

// The sections the form shows, those left without any input aside.
export const placeBlocks = ({
  blocks,
  t
}: {
  blocks: Blocks;
  t: TFunction;
}): Array<PlacedSection> =>
  placeLayoutBlocks({
    blocks,
    idPrefix: serviceTemplateResource.idPrefix,
    layout,
    t
  });
