import { userAtom } from '@centreon/ui-context';

import { createStore, Provider, useAtomValue } from 'jotai';
import { type ReactElement, type ReactNode, useEffect, useState } from 'react';

interface Props {
  children: ReactNode;
}

/**
 * Gives the LineChart inside a Jotai store of its own. Its hover, tooltip and zoom state are module atoms of
 * @centreon/ui: with several charts in one store, hovering one draws its tooltip on all the others, and a zoom
 * dragged on one is applied by each of them with its own scale. The user, which the chart reads to format dates in
 * the user's locale and time zone, is copied in and kept up to date.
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
