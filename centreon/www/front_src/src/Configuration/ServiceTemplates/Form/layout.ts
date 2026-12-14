import type { TFunction } from 'i18next';

import { 
  schedulingColumns,stackedColumns, 
  stackedColumns,
  twoColumnsFromNarrow,twoColumnsFromWide, 
  twoColumnsFromWide, 
  stackedColumns,
  threeColumnsFromWide,
  twoColumnsFromWide} from '../../ResourceForm/grid';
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
  labelMonitoringEngine,
  labelMonitoringEngineSchedulingOptions,
  labelNotifications,
  labelRelations,
  labelSchedulingOptions,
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
    nodes: [
      {
        // As a service's: the command on the left, over the parent template;
        // the macros on the right.
        className: twoColumnsFromWide,
        columnSeparator: true,
        columns: [
          {
            className: stackedColumns,
            columns: ['checkCommand', 'templates'],
            name: 'check-command-template'
          },
          'macros'
        ],
        name: 'check-command-layout'
      }
    ]
  },
  {
    label: labelRelations,
    nodes: [
      {
        // The linked host templates and traps on the left, the
        // classification of the template on the right, as on a service.
        className: twoColumnsFromNarrow,
        columnSeparator: true,
        columns: [
          {
            className: stackedColumns,
            columns: ['linkedHostTemplates', 'snmpTraps'],
            name: 'relations-links'
          },
          {
            className: stackedColumns,
            columns: ['categories', 'severity', 'graphTemplate'],
            name: 'relations-classification'
          }
        ],
        name: 'relations-layout'
      }
    ]
  },
  {
    label: labelMonitoringEngineSchedulingOptions,
    nodes: [
      {
        // Note, note URL, icon and alt icon | action URL: as a service's,
        // without the geographic coordinates.
        className: twoColumnsFromNarrow,
        columns: ['notesAndIcons', 'actionUrl'],
        name: 'monitoring-engine',
        title: labelMonitoringEngine
      },
      {
        // The check numbers, then the Yes / No / Default buttons, which a
        // cloud platform leaves out.
        className: schedulingColumns,
        columnSeparator: true,
        columns: ['checkPeriodAndIntervals', 'activeAndPassiveChecks'],
        name: 'scheduling-options',
        title: labelSchedulingOptions
      }
    ]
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
