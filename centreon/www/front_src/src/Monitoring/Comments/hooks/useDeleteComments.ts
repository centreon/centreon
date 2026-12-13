import { useBatchDelete } from '../../shared/hooks/useBatchDelete';
import { useRefreshListing } from '../../shared/hooks/useRefreshListing';
import { getCommentEndpoint } from '../api/endpoints';
import {
  labelDeletionRequested,
  labelNoDeletionDone,
  labelSomeDeletionsFailed
} from '../translatedLabels';
import { commentsQueryKey } from './useComments';

const labels = {
  done: labelDeletionRequested,
  noneDone: labelNoDeletionDone,
  someFailed: labelSomeDeletionsFailed
};

interface UseDeleteCommentsState {
  // Resolves with the ids whose deletion failed but may succeed if sent again.
  deleteComments: (ids: Array<number>) => Promise<Array<number>>;
  isMutating: boolean;
}

// Each delete names one comment: a selection becomes one request per comment,
// sent together. The listing is refreshed whatever happened, as even a
// partial failure changed comments: see useRefreshListing.
export const useDeleteComments = (): UseDeleteCommentsState => {
  const refreshComments = useRefreshListing(commentsQueryKey);

  const { deleteItems, isMutating } = useBatchDelete({
    getEndpoint: getCommentEndpoint,
    labels,
    onSettled: refreshComments
  });

  return { deleteComments: deleteItems, isMutating };
};
