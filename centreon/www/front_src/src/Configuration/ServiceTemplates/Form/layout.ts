import type { TFunction } from 'i18next';

import {
  stackedColumns,
  threeColumnsFromWide,
  twoColumnsFromWide
} from '../../ResourceForm/grid';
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
    label: labelNotifications,
    nodes: []
  },
  {
    label: labelAdvanced,
    nodes: [
      {
        // As the Services form: auto-remediation | freshness and
        // acknowledgement | flapping; the cloud keeps the first two only.
        className: (count) =>
          count === 3 ? threeColumnsFromWide : twoColumnsFromWide,
        columnSeparator: true,
        columns: [
          'eventHandler',
          {
            className: stackedColumns,
            columns: ['freshness', 'acknowledgmentTimeout'],
            name: 'freshness-layout'
          },
          'flapping'
        ],
        name: 'advanced-layout'
      },
      // On-premise only: below, full width.
      'obsessRetainAndStalking',
      // Full width, under the other advanced fields.
      'comment'
    ]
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
