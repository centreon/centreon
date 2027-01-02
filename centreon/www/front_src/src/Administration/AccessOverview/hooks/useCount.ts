import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';

// 1,240 or 1 240: as the language of the user writes it.
export const useCount = (): ((count: number) => string) => {
  const { locale } = useAtomValue(userAtom);
  const format = new Intl.NumberFormat(locale?.replace('_', '-'));

  return (count) => format.format(count);
};
