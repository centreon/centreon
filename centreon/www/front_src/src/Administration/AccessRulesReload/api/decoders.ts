import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import type { ConnectedUser } from '../models';

const connectedUserDecoder = JsonDecoder.object<ConnectedUser>(
  {
    id: JsonDecoder.number,
    isReloadPending: JsonDecoder.boolean,
    lastActivity: JsonDecoder.nullable(JsonDecoder.string),
    name: JsonDecoder.string,
    sessionsCount: JsonDecoder.number
  },
  'Connected user',
  {
    isReloadPending: 'is_reload_pending',
    lastActivity: 'last_activity',
    sessionsCount: 'sessions_count'
  }
);

export const connectedUsersDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: connectedUserDecoder,
  entityDecoderName: 'Connected user',
  listingDecoderName: 'Connected users'
});
