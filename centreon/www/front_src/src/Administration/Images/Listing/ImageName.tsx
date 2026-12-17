import type { ComponentColumnProps } from '@centreon/ui';

import { useSetAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { requestPanelAtom } from '../atoms';
import { useImageDrag } from '../hooks/useImageDrag';
import type { Image } from '../models';
import { labelDragToFolder } from '../translatedLabels';

// The file name of the image. The pointer goes to the wrapper, which drags
// the image onto a folder and lets the row open it: some browsers start no
// drag from a button. The button opens the image from the keyboard.
const ImageName = ({ row }: ComponentColumnProps): ReactElement => {
  const { t } = useTranslation();
  const requestPanel = useSetAtom(requestPanelAtom);
  const image = row as unknown as Image;
  const drag = useImageDrag(image);
  const fileName = image.path;
  const hint = drag.draggable
    ? t(labelDragToFolder, {
        interpolation: { escapeValue: false },
        name: fileName
      })
    : fileName;

  return (
    <span
      className={`block min-w-0 truncate ${drag.draggable ? 'cursor-grab' : 'cursor-pointer'}`}
      title={hint}
      {...drag}
    >
      <button
        className="pointer-events-none max-w-full truncate border-0 bg-transparent p-0 text-left text-inherit [font:inherit]"
        onClick={(event) => {
          // The row would open it again.
          event.stopPropagation();
          requestPanel({ imageId: image.id, mode: 'details' });
        }}
        // The hint for assistive technologies: the pointer shows the
        // wrapper's.
        title={hint}
        type="button"
      >
        {fileName}
      </button>
    </span>
  );
};

export default ImageName;
