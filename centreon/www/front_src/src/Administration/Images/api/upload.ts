import type { UploadOutcome } from '../models';
import { sameSiteHeader, uploadEndpoint } from './endpoints';
import { getErrorMessage, imageNameTakenCode, isNameTaken } from './errors';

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

// Past this long without any progress nor answer, the upload fails and frees
// its slot. Counted from the last sign of life, not from the start: uploads
// share the bandwidth, and the server may wait for a folder lock.
export const uploadIdleTimeoutMs = 2 * 60 * 1000;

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

// The body of an answer, if it is JSON: a web server in front may answer in
// HTML.
const parseBody = (responseText: string): unknown => {
  try {
    return JSON.parse(responseText);
  } catch {
    return null;
  }
};

interface UploadImageParameters extends UploadParameters {
  messages: UploadMessages;
}

// Sends one file through XMLHttpRequest, as `fetch` does not report how far
// an upload has gone. Like the requests of `customFetch`, it goes to the
// same origin with the session cookie. Its content type is left to the
// browser, which sets the multipart boundary.
export const uploadImage = ({
  messages,
  onProgress,
  ...parameters
}: UploadImageParameters): Promise<UploadOutcome> =>
  new Promise((resolve) => {
    const request = new XMLHttpRequest();
    let idleTimer: ReturnType<typeof setTimeout> | undefined;
    let isSettled = false;

    const settle = (outcome: UploadOutcome): void => {
      if (isSettled) {
        return;
      }
      isSettled = true;
      clearTimeout(idleTimer);
      resolve(outcome);
    };

    // A silent request is given up, but the server may have stored the file
    // meanwhile: the message says so.
    const waitForProgress = (): void => {
      if (isSettled) {
        return;
      }
      clearTimeout(idleTimer);
      idleTimer = setTimeout(() => {
        settle({ kind: 'failed', message: messages.timedOut });
        request.abort();
      }, uploadIdleTimeoutMs);
    };

    request.open('POST', uploadEndpoint);
    request.setRequestHeader(sameSiteHeader.name, sameSiteHeader.value);
    request.upload.addEventListener('progress', (event) => {
      waitForProgress();
      if (event.lengthComputable && event.total > 0) {
        onProgress(event.loaded / event.total);
      }
    });
    request.addEventListener('progress', waitForProgress);
    request.addEventListener('readystatechange', waitForProgress);
    request.addEventListener('load', () => {
      const { responseText, status } = request;

      if (status >= 200 && status < 300) {
        onProgress(1);
        settle({ kind: 'uploaded' });

        return;
      }

      const refusal = {
        additionalInformation: parseBody(responseText),
        statusCode: status
      };
      const apiMessage = getErrorMessage(refusal);

      // Only a name taken in the folder can be overwritten.
      if (isNameTaken({ code: imageNameTakenCode, error: refusal })) {
        settle({ kind: 'conflict', message: apiMessage ?? messages.failed });

        return;
      }

      settle({
        kind: 'failed',
        // A body too large is often refused by the web server, in HTML.
        message:
          status === 413 ? messages.tooLarge : (apiMessage ?? messages.failed)
      });
    });
    request.addEventListener('error', () => {
      settle({ kind: 'failed', message: messages.unreachable });
    });
    request.addEventListener('abort', () => {
      settle({ kind: 'failed', message: messages.failed });
    });

    // Armed once sent: a send that throws leaves no timer behind.
    request.send(buildUploadFormData(parameters));
    waitForProgress();
  });
