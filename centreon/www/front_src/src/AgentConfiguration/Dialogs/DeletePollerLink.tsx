import { Typography } from '@mui/material';

import { Method, useMutationQuery } from '@centreon/ui';
import { Modal } from '@centreon/ui/components';

import { useQueryClient } from '@tanstack/react-query';
import { useAtom } from 'jotai';
import type { ReactElement } from 'react';
import { Trans, useTranslation } from 'react-i18next';

import {
  agentConfigurationsBaseEndpoint,
  getPollerLinkEndpoint
} from '../api/endpoints';
import { pollerLinkToDeleteAtom } from '../atoms';
import {
  labelCancel,
  labelDelete,
  labelDeletePoller,
  labelDeletePollerConfirmation
} from '../translatedLabels';

const DeletePollerLink = (): ReactElement | null => {
  const { t } = useTranslation();
  const queryClient = useQueryClient();

  const [pollerLink, setPollerLink] = useAtom(pollerLinkToDeleteAtom);

  const { isMutating, mutateAsync } = useMutationQuery<
    object,
    Parameters<typeof getPollerLinkEndpoint>[0]
  >({
    baseEndpoint: agentConfigurationsBaseEndpoint,
    getEndpoint: getPollerLinkEndpoint,
    method: Method.DELETE,
    onSuccess: (_, { _meta }) => {
      queryClient.invalidateQueries({ queryKey: ['listResources'] });
      queryClient.resetQueries({ queryKey: ['getDetails', _meta?.agentId] });
    }
  });

  if (!pollerLink) {
    return null;
  }

  const { agent, poller } = pollerLink;

  const close = (): void => setPollerLink(null);

  const confirm = (): void => {
    mutateAsync({
      _meta: { agentId: agent.id, pollerId: poller.id }
    }).then(close);
  };

  return (
    <Modal onClose={close} open size="large">
      <Modal.Header>{t(labelDeletePoller)}</Modal.Header>
      <Modal.Body>
        <Typography>
          <Trans
            defaults={labelDeletePollerConfirmation}
            values={{ agent: agent.name, poller: poller.name }}
          />
        </Typography>
      </Modal.Body>
      <Modal.Actions
        disabled={isMutating}
        isDanger
        labels={{ cancel: t(labelCancel), confirm: t(labelDelete) }}
        onCancel={close}
        onConfirm={confirm}
      />
    </Modal>
  );
};

export default DeletePollerLink;
