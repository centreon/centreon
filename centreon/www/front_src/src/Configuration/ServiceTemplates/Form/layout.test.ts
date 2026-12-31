import type { TFunction } from 'i18next';

import {
  labelAdvanced,
  labelGeneralInformation,
  labelMonitoringEngineSchedulingOptions,
  labelServiceMonitoringProperties
} from '../translatedLabels';
import { getPlacedBlockIds, layout, placeBlocks } from './layout';
import {
  getAvailableSections,
  getBlocks,
  type SectionContext
} from './sections';

const t = ((label: string): string => label) as TFunction;

// Every form the platform and the mass change can build.
const contexts: Array<[name: string, context: SectionContext]> = [
  ['onPrem', { isCloudPlatform: false, t }],
  [
    'onPrem with additive inheritance',
    { isAdditiveInheritanceEnabled: true, isCloudPlatform: false, t }
  ],
  ['cloud', { isCloudPlatform: true, t }],
  ['onPrem mass change', { isCloudPlatform: false, isMassChange: true, t }],
  ['cloud mass change', { isCloudPlatform: true, isMassChange: true, t }]
];

const getSectionLabels = (context: SectionContext): Array<string> =>
  placeBlocks({ blocks: getBlocks(context), t }).map(({ label }) => label);

describe('layout', () => {
  it('places every block once', () => {
    const placed = getPlacedBlockIds();

    expect(new Set(placed).size).toBe(placed.length);
  });

  it('places nothing no section hands over', () => {
    const handedOver = new Set(
      contexts.flatMap(([, context]) => Object.keys(getBlocks(context)))
    );

    expect(getPlacedBlockIds().filter((id) => !handedOver.has(id))).toEqual([]);
  });

  it.each(contexts)(
    'places every block the sections hand over (%s)',
    (_name, context) => {
      const placed = new Set<string>(getPlacedBlockIds());
      const blockIds = getAvailableSections(context).flatMap(({ section }) =>
        Object.keys(section.getInputs(context))
      );

      // Merged into one object, a block two sections named would hide one.
      expect(new Set(blockIds).size).toBe(blockIds.length);
      expect(blockIds.filter((id) => !placed.has(id))).toEqual([]);
    }
  );

  // Each section's agent adds its label here once it places a block.
  it('shows the sections in the order of the design', () => {
    const shown = getSectionLabels({ isCloudPlatform: false, t });

    expect(shown[0]).toBe(labelGeneralInformation);
    expect(shown[1]).toBe(labelServiceMonitoringProperties);
    expect(shown).toEqual(
      layout.map(({ label }) => label).filter((label) => shown.includes(label))
    );
  });

  // The check numbers stay on cloud, where the Yes / No / Default buttons go.
  it.each(contexts.filter(([, { isMassChange }]) => !isMassChange))(
    'shows the monitoring engine and scheduling options section (%s)',
    (_name, context) => {
      expect(getSectionLabels(context)).toContain(
        labelMonitoringEngineSchedulingOptions
      );
      const blockIds = Object.keys(getBlocks(context));

      expect(blockIds).toEqual(
        expect.arrayContaining([
          'notesAndIcons',
          'actionUrl',
          'checkPeriodAndIntervals'
        ])
      );
      expect(blockIds.includes('activeAndPassiveChecks')).toBe(
        !context.isCloudPlatform
      );
      expect(blockIds).not.toContain('actionUrlAndGeoCoordinates');
    }
  );

  it.each([false, true])(
    'shows the advanced section last (cloud: %s)',
    (isCloudPlatform) => {
      const shown = getSectionLabels({ isCloudPlatform, t });

      expect(shown[shown.length - 1]).toBe(labelAdvanced);
    }
  );

  it('has no general information section in a mass change', () => {
    expect(
      getSectionLabels({ isCloudPlatform: false, isMassChange: true, t })
    ).not.toContain(labelGeneralInformation);
  });
});
