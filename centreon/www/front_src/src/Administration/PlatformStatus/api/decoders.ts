import { JsonDecoder } from 'ts.data.json';

import type { Poller } from '../models';

// The API leaves a null value out.
export const nullable = <T>(
  decoder: JsonDecoder.Decoder<T>
): JsonDecoder.Decoder<T | null> =>
  JsonDecoder.optional(JsonDecoder.nullable(decoder)).map(
    (value) => value ?? null
  );

const pollerDecoder = JsonDecoder.object<Poller>(
  {
    id: JsonDecoder.number,
    isLocal: JsonDecoder.boolean,
    name: JsonDecoder.string
  },
  'Poller',
  { isLocal: 'is_local' }
);

// A page of pollers, in Hydra, as the autocomplete reads it.
export const pollersDecoder = JsonDecoder.object(
  {
    member: JsonDecoder.array(pollerDecoder, 'Pollers'),
    totalItems: JsonDecoder.number
  },
  'Pollers page'
).map(({ member, totalItems }) => ({
  meta: { limit: 30, page: 1, total: totalItems },
  result: member
}));
