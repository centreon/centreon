import type { TFunction } from 'i18next';
import { mergeDeepRight } from 'ramda';

import { labelNone } from '../../ResourceForm/translatedLabels';
import {
  labelNoneNeedsReplacement,
  labelReplacementOverwritesLists
} from '../translatedLabels';
import {
  getMassChangeAdapter,
  getMassChangeDefaultValues,
  getMassChangeWarning
} from './massChange';
import { getBlocks, type PlatformContext } from './sections';

const onPremise: PlatformContext = {
  isAdditiveInheritanceEnabled: true,
  isCloudPlatform: false,
  isMassChange: true
};
const cloud: PlatformContext = { isCloudPlatform: true, isMassChange: true };

const t = ((label: string) => label) as unknown as TFunction;

// The values of a mass change opened on `context`, then edited with `changes`.
const getValues = (
  changes: Record<string, unknown>,
  context: PlatformContext = onPremise
): Record<string, unknown> =>
  mergeDeepRight(getMassChangeDefaultValues(context), changes) as Record<
    string,
    unknown
  >;

const apply = (
  changes: Record<string, unknown>,
  context: PlatformContext = onPremise
): object => getMassChangeAdapter(context)(getValues(changes, context));

const setMode = (
  field: string,
  mode: 'replacement' | 'removal'
): Record<string, unknown> => ({ massChangeModes: { [field]: mode } });

describe('getMassChangeDefaultValues', () => {
  it('imposes nothing: no default tri-state, every list incremental', () => {
    const values = getMassChangeDefaultValues(onPremise);

    expect(JSON.stringify(values)).not.toContain('use_default');
    expect(values.massChangeModes).toEqual({
      categories: 'incremental',
      contacts: 'incremental',
      linkedHostTemplates: 'incremental',
      notificationOptions: 'incremental',
      snmpTraps: 'incremental',
      stalkingOptions: 'incremental'
    });
  });

  it('offers nothing that belongs to one template: name, alias, parent template, macros', () => {
    const offered = Object.keys(getBlocks({ ...onPremise, t }));

    expect(offered).toContain('checkCommand');
    expect(offered).toContain('linkedHostTemplates');
    expect(offered).not.toContain('basicInformation');
    expect(offered).not.toContain('templates');
    expect(offered).not.toContain('macros');
  });
});

describe('getMassChangeAdapter', () => {
  it('sends nothing for an untouched form, on premise and on cloud', () => {
    expect(apply({})).toEqual({});
    expect(apply({}, cloud)).toEqual({});
  });

  it('never sends a name, an alias, a parent template or macros', () => {
    expect(
      Object.keys(
        apply({ categories: [{ id: 3, name: 'Web' }] }) as Record<
          string,
          unknown
        >
      )
    ).toEqual(['category_ids_to_add']);
  });

  it('adds to each template what an incremental list picks', () => {
    expect(
      apply({
        categories: [{ id: 3, name: 'Web' }],
        linkedHostTemplates: [{ id: 11, name: 'OS-Linux-SNMP' }],
        snmpTraps: [{ id: 21, name: 'Generic - linkDown' }]
      })
    ).toEqual({
      category_ids_to_add: [3],
      host_template_ids_to_add: [11],
      trap_ids_to_add: [21]
    });
  });

  it('replaces a list set to Replacement, emptying it when nothing is picked', () => {
    expect(
      apply({
        ...mergeDeepRight(
          setMode('linkedHostTemplates', 'replacement'),
          setMode('snmpTraps', 'replacement')
        ),
        linkedHostTemplates: [{ id: 12, name: 'OS-Windows-SNMP' }]
      })
    ).toEqual({ host_template_ids: [12], trap_ids: [] });
  });

  it('takes out of each template what a list set to Removal picks', () => {
    expect(
      apply({
        ...mergeDeepRight(
          setMode('categories', 'removal'),
          setMode('linkedHostTemplates', 'removal')
        ),
        categories: [{ id: 4, name: 'Database' }],
        linkedHostTemplates: [{ id: 13, name: 'App-DB-MySQL' }]
      })
    ).toEqual({
      category_ids_to_remove: [4],
      host_template_ids_to_remove: [13]
    });
  });

  it('sends a picked scalar alone, under its group', () => {
    expect(apply({ schedulingOptions: { maxCheckAttempts: 3 } })).toMatchObject(
      { monitoring_engine: { max_check_attempts: 3 } }
    );
  });

  it('sends no SNMP trap on cloud, whatever is picked', () => {
    expect(
      apply(
        {
          ...setMode('snmpTraps', 'replacement'),
          linkedHostTemplates: [{ id: 11, name: 'OS-Linux-SNMP' }]
        },
        cloud
      )
    ).toEqual({ host_template_ids_to_add: [11] });
  });
});

describe('getMassChangeWarning', () => {
  it('warns nothing for incremental lists', () => {
    expect(getMassChangeWarning({ t, values: getValues({}) })).toBeNull();
  });

  it('warns that a list set to Replacement overwrites those of the templates', () => {
    expect(
      getMassChangeWarning({
        t,
        values: getValues(setMode('categories', 'replacement'))
      })
    ).toBe(labelReplacementOverwritesLists);
  });

  it('warns that None needs Replacement', () => {
    expect(
      getMassChangeWarning({
        t,
        values: getValues({ notifications: { options: [labelNone] } })
      })
    ).toBe(labelNoneNeedsReplacement);
  });
});
