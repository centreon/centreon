import { JsonDecoder } from 'ts.data.json';

import type { ActionResult } from '../models';

export const actionResultDecoder = JsonDecoder.object<ActionResult>(
  {
    result: JsonDecoder.nullable(
      JsonDecoder.object<Required<ActionResult['result']>>(
        { message: JsonDecoder.nullable(JsonDecoder.string) },
        'ActionResultDetail'
      )
    ),
    status: JsonDecoder.boolean
  },
  'ActionResult'
);
