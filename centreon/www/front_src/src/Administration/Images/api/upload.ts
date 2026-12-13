import type { UploadOutcome } from '../models';
import { uploadErrorDecoder } from './decoders';
import { sameSiteHeader, uploadEndpoint } from './endpoints';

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

// Sends one file through XMLHttpRequest, as `fetch` does not report how far
// an upload has gone. Like the requests of `customFetch`, it goes to the
// same origin with the session cookie. Its content type is left to the
// browser, which sets the multipart boundary.
export const uploadImage = (
  { onProgress, ...parameters }: UploadParameters,
  messages: UploadMessages
): Promise<UploadOutcome> =>
  new Promise((resolve) => {
    const request = new XMLHttpRequest();

    request.open('POST', uploadEndpoint);
    request.setRequestHeader(sameSiteHeader.name, sameSiteHeader.value);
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
