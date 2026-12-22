import type { TFunction } from 'i18next';

import { getDetailDecoder, getPayload } from '../../../ResourceForm/blocks';
import { getServiceTemplateResponse } from '../../Specs/utils';
import { labelRelations } from '../../translatedLabels';
import { layout } from '../layout';
import { relationsBlocks } from './relations';

const t = ((label: string): string => label) as TFunction;

const decode = (id: number, isCloudPlatform = false) =>
  getDetailDecoder<Record<string, unknown>>({
    blocks: relationsBlocks,
    context: { isCloudPlatform },
    name: 'Service template'
  }).decode(getServiceTemplateResponse(id));

const values = {
  categories: [{ id: 3, name: 'Web' }],
  graphTemplate: { id: 7, name: 'CPU' },
  linkedHostTemplates: [
    { id: 11, name: 'OS-Linux-SNMP' },
    { id: 12, name: 'OS-Windows-SNMP' }
  ],
  severity: { id: 1, level: 2, name: 'Major' },
  snmpTraps: [{ id: 21, name: 'Generic - linkDown' }]
};

describe('Service template relations', () => {
  it('reads the linked host templates from the detail', () => {
    const result = decode(1);

    expect(result.isOk()).toBe(true);
    expect(result.isOk() && result.value).toMatchObject({
      linkedHostTemplates: values.linkedHostTemplates,
      snmpTraps: values.snmpTraps
    });
  });

  it('opens a detail that leaves every relation out on none', () => {
    const result = decode(4);

    expect(result.isOk() && result.value).toEqual({
      categories: [],
      graphTemplate: null,
      linkedHostTemplates: [],
      severity: null,
      snmpTraps: []
    });
  });

  it('opens a detail with empty lists and null relations on none', () => {
    const result = decode(2);

    expect(result.isOk() && result.value).toEqual({
      categories: [],
      graphTemplate: null,
      linkedHostTemplates: [],
      severity: null,
      snmpTraps: []
    });
  });

  it('sends every relation on-premise, as ids', () => {
    expect(
      getPayload(relationsBlocks, values, { isCloudPlatform: false })
    ).toEqual({
      category_ids: [3],
      graph_template_id: 7,
      host_template_ids: [11, 12],
      severity_id: 1,
      trap_ids: [21]
    });
  });

  it('sends the linked host templates on cloud, but no trap nor graph template', () => {
    expect(
      getPayload(relationsBlocks, values, { isCloudPlatform: true })
    ).toEqual({
      category_ids: [3],
      host_template_ids: [11, 12],
      severity_id: 1
    });
  });

  it('never sends a service group', () => {
    expect(
      getPayload(relationsBlocks, values, { isCloudPlatform: false })
    ).not.toHaveProperty('service_group_ids');
    expect(
      relationsBlocks.flatMap((block) =>
        Object.keys(block.getInputs({ isCloudPlatform: false, t }))
      )
    ).not.toContain('groups');
  });

  it('places its blocks in the relations section only', () => {
    const relations = layout.find(({ label }) => label === labelRelations);

    expect(JSON.stringify(relations?.nodes)).toContain('linkedHostTemplates');
    expect(
      layout
        .filter(({ label }) => label !== labelRelations)
        .map(({ nodes }) => JSON.stringify(nodes))
        .join()
    ).not.toMatch(
      /linkedHostTemplates|snmpTraps|categories|severity|graphTemplate/
    );
  });
});
