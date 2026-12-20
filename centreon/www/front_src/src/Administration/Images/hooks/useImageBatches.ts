import { Method } from '@centreon/ui';

import {
  labelImageDeleted,
  labelImageMoved,
  labelImagesDeleted,
  labelImagesMoved,
  labelNoDeletionDone,
  labelNoMoveDone,
  labelSomeDeletionsFailed,
  labelSomeMovesFailed
} from '../translatedLabels';
import { useBatchRequests } from './useBatchRequests';
import { useRefreshImages } from './useRefreshImages';

const deleteLabels = {
  doneMany: labelImagesDeleted,
  doneOne: labelImageDeleted,
  noneDone: labelNoDeletionDone,
  someFailed: labelSomeDeletionsFailed
};

const moveLabels = {
  doneMany: labelImagesMoved,
  doneOne: labelImageMoved,
  noneDone: labelNoMoveDone,
  someFailed: labelSomeMovesFailed
};

interface BatchState {
  isMutating: boolean;
  // Resolves with the ids whose request failed.
  run: (ids: Array<number>) => Promise<Array<number>>;
}

// Each delete names one image: a selection becomes one request per image,
// a few at a time. The listing is refreshed whatever happened, as even a
// partial failure changed images.
export const useDeleteImages = (): BatchState => {
  const refresh = useRefreshImages();
  const { isMutating, run } = useBatchRequests({
    labels: deleteLabels,
    method: Method.DELETE,
    onSettled: refresh
  });

  return { isMutating, run: (ids) => run(ids) };
};

// A move changes the folder of each image, keeping its id: the objects that
// show it keep their icon.
export const useMoveImages = (): {
  isMutating: boolean;
  move: (ids: Array<number>, folderId: number) => Promise<Array<number>>;
} => {
  const refresh = useRefreshImages();
  const { isMutating, run } = useBatchRequests({
    labels: moveLabels,
    method: Method.PATCH,
    onSettled: refresh
  });

  return {
    isMutating,
    move: (ids, folderId) => run(ids, { folder_id: folderId })
  };
};
