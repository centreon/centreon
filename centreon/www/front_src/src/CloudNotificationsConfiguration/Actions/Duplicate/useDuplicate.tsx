// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { useQueryClient } from '@tanstack/react-query';
import { useAtom, useSetAtom } from 'jotai';

import {
  duplicatedNotificationAtom,
  isDuplicateDialogOpenAtom
} from '../../atom';
import { NotificationType } from '../../Panel/models';

interface UseDeleteState {
  closeDialog: () => void;
  duplicateItem: ({
    id,
    notification
  }: {
    id: number | null | unknown;
    notification?: NotificationType | Record<string, unknown>;
  }) => void;
  isDialogOpen: boolean;
  openDialog: () => void;
}

const useDuplicate = (): UseDeleteState => {
  const queryClient = useQueryClient();
  const [isDialogOpen, setIsDialogOpen] = useAtom(isDuplicateDialogOpenAtom);
  const setNotification = useSetAtom(duplicatedNotificationAtom);

  const openDialog = (): void => setIsDialogOpen(true);
  const closeDialog = (): void => setIsDialogOpen(false);

  const duplicateItem = ({
    id,
    notification: data
  }: {
    id: number | null | unknown;
    notification?: NotificationType | Record<string, unknown>;
  }): void => {
    // A rule which failed to load is asked again, and the failure told again.
    queryClient.resetQueries({ queryKey: ['duplicateNotification', id] });
    setNotification({
      id: id as number | null,
      // biome-ignore lint/suspicious/noExplicitAny: typing fallback
      notification: data as any
    });
    setIsDialogOpen(true);
  };

  return {
    closeDialog,
    duplicateItem,
    isDialogOpen,
    openDialog
  };
};

export default useDuplicate;
