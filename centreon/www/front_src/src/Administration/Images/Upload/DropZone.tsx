import FileUploadOutlinedIcon from '@mui/icons-material/FileUploadOutlined';

import { Button } from '@centreon/ui/components';

import {
  type ChangeEvent,
  type DragEvent,
  type ReactElement,
  useRef,
  useState
} from 'react';
import { useTranslation } from 'react-i18next';

import {
  labelAcceptedFiles,
  labelBrowse,
  labelDropImages
} from '../translatedLabels';
import { acceptedFileTypes } from '../utils';

interface Props {
  onFiles: (files: Array<File>) => void;
}

const hasFiles = (event: DragEvent): boolean =>
  event.dataTransfer.types.includes('Files');

// Where images are dropped, or picked from a file browser, several at once.
// Every file is taken: those that cannot be sent say why in the list, one by
// one, rather than refusing the whole drop.
const DropZone = ({ onFiles }: Props): ReactElement => {
  const { t } = useTranslation();
  const inputRef = useRef<HTMLInputElement>(null);
  const [isDraggingOver, setIsDraggingOver] = useState(false);

  const dragOver = (event: DragEvent): void => {
    if (!hasFiles(event)) {
      return;
    }

    event.preventDefault();
    event.dataTransfer.dropEffect = 'copy';
    setIsDraggingOver(true);
  };

  // Leaving for one of its own children is still being over it.
  const dragLeave = (event: DragEvent): void => {
    if (
      event.relatedTarget instanceof Node &&
      event.currentTarget.contains(event.relatedTarget)
    ) {
      return;
    }

    setIsDraggingOver(false);
  };

  const drop = (event: DragEvent): void => {
    event.preventDefault();
    setIsDraggingOver(false);
    onFiles(Array.from(event.dataTransfer.files));
  };

  const pick = (event: ChangeEvent<HTMLInputElement>): void => {
    onFiles(Array.from(event.target.files ?? []));
    // The same file picked again is a new pick.
    event.target.value = '';
  };

  return (
    // biome-ignore lint/a11y/noStaticElementInteractions: a drop target; the Browse button is the keyboard's way
    <div
      className={`flex flex-col items-center gap-2 rounded-md border-2 border-dashed p-6 text-center ${
        isDraggingOver
          ? 'border-primary-main bg-primary-light dark:bg-primary-dark'
          : 'border-divider'
      }`}
      data-dragging-over={isDraggingOver}
      onDragLeave={dragLeave}
      onDragOver={dragOver}
      onDrop={drop}
    >
      <FileUploadOutlinedIcon className="text-text-secondary" />
      <p className="m-0 font-medium text-text-primary">{t(labelDropImages)}</p>
      <Button
        onClick={() => inputRef.current?.click()}
        size="small"
        variant="secondary"
      >
        {t(labelBrowse)}
      </Button>
      <p className="m-0 text-sm text-text-secondary">{t(labelAcceptedFiles)}</p>
      <input
        accept={acceptedFileTypes}
        aria-label={t(labelBrowse)}
        className="sr-only"
        multiple
        onChange={pick}
        ref={inputRef}
        tabIndex={-1}
        type="file"
      />
    </div>
  );
};

export default DropZone;
