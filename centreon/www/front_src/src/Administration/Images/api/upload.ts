import type { UploadOutcome } from '../models';
import { uploadErrorDecoder } from './decoders';
import { uploadEndpoint } from './endpoints';

interface UploadParameters {
  comment: string;
  file: File;
  folderId: number;
  // Replace the image of the same name in the folder, keeping its id.
  overwrite: boolean;
  // From 0 to 1, as the file goes up.
  onProgress: (progress: number) => void;
}

// What the request says when it fails: the API's reason, or the label given
// for an answer without one.
export interface UploadMessages {
  failed: string;
  tooLarge: string;
  unreachable: string;
}

export const buildUploadFormData = ({
  comment,
  file,
  folderId,
  overwrite
}: Omit<UploadParameters, 'onProgress'>): FormData => {
  const formData = new FormData();

  formData.append('file', file, file.name);
  formData.append('folder_id', String(folderId));
  // Sent only when they say something, as the query parameters.
  if (comment.trim() !== '') {
    formData.append('comment', comment.trim());
  }
  if (overwrite) {
    formData.append('overwrite', 'true');
  }

  return formData;
};

const readMessage = (responseText: string, fallback: string): string => {
  try {
    const decoded = uploadErrorDecoder.decode(JSON.parse(responseText));

    return decoded.isOk() ? decoded.value.message : fallback;
  } catch {
    return fallback;
  }
};

// Sends one file, as `fetch` cannot tell how far the upload has gone. The
// request goes where `customFetch` sends the others, from the page, so with
// the same session cookie and no header of its own: the browser sets the
// multipart boundary.
export const uploadImage = (
  { onProgress, ...parameters }: UploadParameters,
  messages: UploadMessages
): Promise<UploadOutcome> =>
  new Promise((resolve) => {
    const request = new XMLHttpRequest();

    request.open('POST', uploadEndpoint);
    request.upload.addEventListener('progress', (event) => {
      if (event.lengthComputable && event.total > 0) {
        onProgress(event.loaded / event.total);
      }
    });
    request.addEventListener('load', () => {
      const { responseText, status } = request;

      if (status >= 200 && status < 300) {
        onProgress(1);
        resolve({ kind: 'uploaded' });

        return;
      }

      if (status === 409) {
        resolve({
          kind: 'conflict',
          message: readMessage(responseText, messages.failed)
        });

        return;
      }

      resolve({
        kind: 'failed',
        // A body too large is often refused by the web server, in HTML.
        message:
          status === 413
            ? messages.tooLarge
            : readMessage(responseText, messages.failed)
      });
    });
    request.addEventListener('error', () => {
      resolve({ kind: 'failed', message: messages.unreachable });
    });

    request.send(buildUploadFormData(parameters));
  });
