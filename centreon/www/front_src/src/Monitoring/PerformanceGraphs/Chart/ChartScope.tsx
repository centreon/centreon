import { userAtom } from '@centreon/ui-context';

import { createStore, Provider, useAtomValue } from 'jotai';
import { type ReactElement, type ReactNode, useEffect, useState } from 'react';

interface Props {
  children: ReactNode;
}

/**
 * A Jotai store per LineChart, whose hover and zoom atoms would otherwise be shared by every chart on the page; the
 * user is copied in, for dates in their locale and time zone.
 */
const ChartScope = ({ children }: Props): ReactElement => {
  const user = useAtomValue(userAtom);
  const [store] = useState(() => {
    const scoped = createStore();
    scoped.set(userAtom, user);

    return scoped;
  });

  useEffect(() => {
    store.set(userAtom, user);
  }, [store, user]);

  return <Provider store={store}>{children}</Provider>;
};

export default ChartScope;
