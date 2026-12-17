import type { ComponentColumnProps } from '@centreon/ui';

import { useSetAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import { requestPanelAtom } from '../atoms';
import { useImageDrag } from '../hooks/useImageDrag';
import type { Image } from '../models';
import { labelDragToFolder } from '../translatedLabels';

// The file name of the image, a button opening the image in the panel: the
// keyboard's way to what a click on the row does. Dragged, it moves the
// image to the folder it is dropped on.
const ImageName = ({ row }: ComponentColumnProps): JSX.Element => {
  const { t } = useTranslation();
  const requestPanel = useSetAtom(requestPanelAtom);
  const image = row as unknown as Image;
  const drag = useImageDrag(image);
  const fileName = image.path;

  return (
    <button
      className={`block min-w-0 max-w-full truncate border-0 bg-transparent p-0 text-left text-inherit [font:inherit] ${drag.draggable ? 'cursor-grab' : 'cursor-pointer'}`}
      onClick={(event) => {
        // The row would open it again.
        event.stopPropagation();
        requestPanel({ imageId: image.id, mode: 'details' });
      }}
      title={
        drag.draggable
          ? t(labelDragToFolder, {
              interpolation: { escapeValue: false },
              name: fileName
            })
          : fileName
      }
      type="button"
      {...drag}
    >
      {fileName}
    </button>
  );
};

export default ImageName;
