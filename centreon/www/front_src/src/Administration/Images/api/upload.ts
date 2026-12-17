import type { UploadOutcome } from '../models';
import { apiErrorDecoder } from './decoders';
import { sameSiteHeader, uploadEndpoint } from './endpoints';
import { imageNameTakenCode } from './errors';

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
  timedOut: string;
  tooLarge: string;
  unreachable: string;
}

// Past this without an answer, the upload fails and frees its slot: 2 MB at
// 64 kbit/s takes about 4 minutes.
export const uploadTimeoutMs = 5 * 60 * 1000;

export const buildUploadFormData = ({
  comment,
  file,
  folderId,
  overwrite
}: Omit<UploadParameters, 'onProgress'>): FormData => {
  const formData = new FormData();

  formData.append('file', file, file.name);
  formData.append('folder_id', String(folderId));
  // Optional fields are sent only when set.
  if (comment.trim() !== '') {
    formData.append('comment', comment.trim());
  }
  if (overwrite) {
    formData.append('overwrite', 'true');
  }

  return formData;
};

// The refusal in the body, if it reads as one: a web server in front may
// answer in HTML.
const readError = (
  responseText: string
): { code?: number; message: string } | null => {
  try {
    const decoded = apiErrorDecoder.decode(JSON.parse(responseText));

    return decoded.isOk() ? decoded.value : null;
  } catch {
    return null;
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

      const error = readError(responseText);

      // Only a name taken in the folder can be overwritten.
      if (status === 409 && error?.code === imageNameTakenCode) {
        resolve({ kind: 'conflict', message: error.message });

        return;
      }

      resolve({
        kind: 'failed',
        // A body too large is often refused by the web server, in HTML.
        message:
          status === 413
            ? messages.tooLarge
            : (error?.message ?? messages.failed)
      });
    });
    request.addEventListener('error', () => {
      resolve({ kind: 'failed', message: messages.unreachable });
    });
    request.addEventListener('timeout', () => {
      resolve({ kind: 'failed', message: messages.timedOut });
    });
    request.addEventListener('abort', () => {
      resolve({ kind: 'failed', message: messages.failed });
    });

    request.timeout = uploadTimeoutMs;
    request.send(buildUploadFormData(parameters));
  });
