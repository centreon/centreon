// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { useQueryClient } from '@tanstack/react-query';
import { useAtom, useSetAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import {
  duplicatedNotificationAtom,
  isDuplicateDialogOpenAtom,
  isPanelOpenAtom
} from '../../atom';
import { NotificationType } from '../../Panel/models';
import {
  labelFailedToDuplicateNotification,
  labelNotificationDuplicated
} from '../../translatedLabels';
import useDuplicateRequest from '../api/useDuplicateRequest';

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
  isNotificationLoaded: boolean;
  openDialog: () => void;
  submit: (
    values: unknown,
    {
      setSubmitting,
      resetForm
    }: {
      resetForm: (nextState?: unknown) => void;
      setSubmitting: (isSubmitting: boolean) => void;
    }
  ) => Promise<void>;
}

const useDuplicate = (): UseDeleteState => {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const [isDialogOpen, setIsDialogOpen] = useAtom(isDuplicateDialogOpenAtom);
  const [notification, setNotification] = useAtom(duplicatedNotificationAtom);
  const setIsPanelOpen = useSetAtom(isPanelOpenAtom);

  const openDialog = (): void => setIsDialogOpen(true);
  const closeDialog = (): void => setIsDialogOpen(false);
  const closePanel = (): void => setIsPanelOpen(false);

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

  const onSettled = (): void => {
    closeDialog();
    closePanel();
  };

  const { isNotificationLoaded, submit } = useDuplicateRequest({
    labelFailed: t(labelFailedToDuplicateNotification),
    labelSuccess: t(labelNotificationDuplicated),
    notificationId: notification?.id,
    onSettled,
    payload: notification?.notification
  });

  return {
    closeDialog,
    duplicateItem,
    isDialogOpen,
    isNotificationLoaded,
    openDialog,
    submit
  };
};

export default useDuplicate;
