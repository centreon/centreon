import { JsonDecoder } from 'ts.data.json';

import type { FieldBlock, NamedEntity, ResourceOptions } from '../models';
import { getRelationListBlock } from './relationList';

interface Trap {
  id: number;
  name: string;
  vendor?: NamedEntity | null;
}

// A trap reads `vendor - trap`, as in the legacy form: the selector sends the
// vendor apart, as `{ id, name }`.
export const trapDecoder = JsonDecoder.object<Trap>(
  {
    id: JsonDecoder.number,
    name: JsonDecoder.string,
    vendor: JsonDecoder.optional(
      JsonDecoder.nullable(
        JsonDecoder.object<NamedEntity>(
          { id: JsonDecoder.number, name: JsonDecoder.string },
          'Vendor'
        )
      )
    )
  },
  'Trap'
).map<NamedEntity>(({ id, name, vendor }) => ({
  id,
  name: vendor ? `${vendor.name} - ${name}` : name
}));

// The SNMP traps that update a service or a service template. On-premise
// only: the cloud API has no trap and refuses them. A detail without them
// opens on none, as the previous service form did.
export const getSnmpTrapsBlock = ({
  endpoint,
  label,
  resource
}: {
  endpoint: string;
  // Untranslated.
  label: string;
  resource: ResourceOptions;
}): FieldBlock<Record<'snmpTraps', Array<NamedEntity>>> =>
  getRelationListBlock({
    decoderNames: ['Trap', 'Traps'],
    detailKey: 'traps',
    endpoint,
    entityDecoder: trapDecoder,
    id: 'snmpTraps',
    isAvailable: ({ isCloudPlatform }) => !isCloudPlatform,
    label,
    name: 'traps',
    payloadKey: 'trap_ids',
    resource,
    withOptionalDetailKey: true
  });
