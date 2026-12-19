import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import type {
  Session,
  SessionLdap,
  SessionPosition,
  SessionUser
} from '../models';

const nullableString = JsonDecoder.optional(
  JsonDecoder.nullable(JsonDecoder.string)
).map((value) => value ?? null);

const userDecoder = JsonDecoder.object<SessionUser>(
  {
    id: JsonDecoder.number,
    isAdmin: JsonDecoder.boolean,
    name: JsonDecoder.string
  },
  'Session user',
  { isAdmin: 'is_admin' }
);

const positionDecoder = JsonDecoder.object<SessionPosition>(
  { name: JsonDecoder.string, url: JsonDecoder.string },
  'Session position'
);

const ldapDecoder = JsonDecoder.object<SessionLdap>(
  { lastSynchronization: nullableString },
  'Session LDAP details',
  { lastSynchronization: 'last_synchronization' }
);

const nullable = <T>(
  decoder: JsonDecoder.Decoder<T>
): JsonDecoder.Decoder<T | null> =>
  JsonDecoder.optional(JsonDecoder.nullable(decoder)).map(
    (value) => value ?? null
  );

export const sessionDecoder = JsonDecoder.object<Session>(
  {
    id: JsonDecoder.number,
    ipAddress: nullableString,
    lastRequest: nullableString,
    ldap: nullable(ldapDecoder),
    position: nullable(positionDecoder),
    user: userDecoder
  },
  'Session',
  { ipAddress: 'ip_address', lastRequest: 'last_request' }
);

export const sessionsListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: sessionDecoder,
  entityDecoderName: 'Session',
  listingDecoderName: 'Sessions list'
});
