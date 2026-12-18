import { useSetAtom } from 'jotai';
import type { DragEvent } from 'react';

import { draggedImageAtom } from '../atoms';
import type { Image } from '../models';
import { usePermissions } from './usePermissions';

// The type the dragged data is set under: other pages, or the desktop, do not
// take it for a file.
export const imageDragType = 'application/x-centreon-image';

interface ImageDrag {
  draggable?: boolean;
  onDragEnd?: () => void;
  onDragStart?: (event: DragEvent) => void;
}

// Makes an image draggable onto a folder, for the users who may move it. The
// image is kept in the store meanwhile: a drop target cannot read the dragged
// data before the drop, and must know where the image comes from.
export const useImageDrag = (image: Image): ImageDrag => {
  const { canWrite } = usePermissions();
  const setDraggedImage = useSetAtom(draggedImageAtom);

  if (!canWrite) {
    return {};
  }

  return {
    draggable: true,
    onDragEnd: () => setDraggedImage(null),
    onDragStart: (event) => {
      event.dataTransfer.setData(imageDragType, String(image.id));
      event.dataTransfer.effectAllowed = 'move';
      setDraggedImage(image);
    }
  };
};
