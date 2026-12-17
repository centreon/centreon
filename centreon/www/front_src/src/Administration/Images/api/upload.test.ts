import { imageNameTakenCode } from './errors';
import {
  buildUploadFormData,
  uploadIdleTimeoutMs,
  uploadImage
} from './upload';

const file = new File(['x'], 'logo.png', { type: 'image/png' });

describe('buildUploadFormData', () => {
  it('sends the file and its folder, nothing more by default', () => {
    const formData = buildUploadFormData({
      comment: ' ',
      file,
      folderId: 3,
      overwrite: false
    });

    expect((formData.get('file') as File).name).toBe('logo.png');
    expect(formData.get('folder_id')).toBe('3');
    expect(formData.has('comment')).toBe(false);
    expect(formData.has('overwrite')).toBe(false);
  });

  it('sends the comment, trimmed, and asks to overwrite', () => {
    const formData = buildUploadFormData({
      comment: ' Brand ',
      file,
      folderId: 3,
      overwrite: true
    });

    expect(formData.get('comment')).toBe('Brand');
    expect(formData.get('overwrite')).toBe('true');
  });
});

// An XMLHttpRequest answering at once with the status and the body given.
const answerWith = (status: number, responseText: string): void => {
  class AnsweringRequest {
    private listeners: Record<string, () => void> = {};

    public responseText = responseText;

    public status = status;

    public upload = { addEventListener: (): void => undefined };

    public addEventListener(type: string, listener: () => void): void {
      this.listeners[type] = listener;
    }

    public open(): void {
      this.status = status;
    }

    public send(): void {
      this.listeners.load?.();
    }

    public setRequestHeader(): void {
      this.responseText = responseText;
    }
  }

  window.XMLHttpRequest = AnsweringRequest as unknown as typeof XMLHttpRequest;
};

describe('uploadImage', () => {
  const nativeRequest = window.XMLHttpRequest;
  const messages = {
    failed: 'The image could not be uploaded',
    timedOut: 'Timed out',
    tooLarge: 'Too large',
    unreachable: 'Unreachable'
  };
  const upload = () =>
    uploadImage(
      {
        comment: '',
        file,
        folderId: 3,
        onProgress: () => undefined,
        overwrite: false
      },
      messages
    );

  afterEach(() => {
    window.XMLHttpRequest = nativeRequest;
  });

  it('reads a name taken in the folder as a conflict to settle', async () => {
    const message = 'An image named "logo" already exists in this folder.';
    answerWith(409, JSON.stringify({ code: imageNameTakenCode, message }));

    await expect(upload()).resolves.toEqual({ kind: 'conflict', message });
  });

  it('reads another conflict as a failure, in the words of the API', async () => {
    const message = 'A folder named "logos" already exists.';
    answerWith(409, JSON.stringify({ code: 40_902, message }));

    await expect(upload()).resolves.toEqual({ kind: 'failed', message });
  });

  it('reads a conflict answered in HTML as a failure', async () => {
    answerWith(409, '<html><body>Conflict</body></html>');

    await expect(upload()).resolves.toEqual({
      kind: 'failed',
      message: messages.failed
    });
  });

  it('rejects when the request cannot be sent, leaving no timer behind', async () => {
    jest.useFakeTimers();

    class FailingRequest {
      public upload = { addEventListener: (): void => undefined };

      public addEventListener = (): void => undefined;

      public open = (): void => undefined;

      public send = (): void => {
        throw new Error('A bug');
      };

      public setRequestHeader = (): void => undefined;
    }
    window.XMLHttpRequest = FailingRequest as unknown as typeof XMLHttpRequest;

    try {
      await expect(upload()).rejects.toThrow('A bug');
      expect(jest.getTimerCount()).toBe(0);
    } finally {
      jest.useRealTimers();
    }
  });

  describe('without any sign of life', () => {
    // A request that never answers, telling how far its body has gone when
    // the test says so.
    let sendProgress: () => void = () => undefined;
    let aborted = false;

    beforeEach(() => {
      jest.useFakeTimers();
      aborted = false;

      class SilentRequest {
        private listeners: Record<string, () => void> = {};

        public upload = {
          addEventListener: (
            _type: string,
            listener: (event: object) => void
          ): void => {
            sendProgress = () =>
              listener({ lengthComputable: true, loaded: 1, total: 2 });
          }
        };

        public abort(): void {
          aborted = true;
          this.listeners.abort?.();
        }

        public addEventListener(type: string, listener: () => void): void {
          this.listeners[type] = listener;
        }

        public open = (): void => undefined;

        public send = (): void => undefined;

        public setRequestHeader = (): void => undefined;
      }
      window.XMLHttpRequest = SilentRequest as unknown as typeof XMLHttpRequest;
    });

    afterEach(() => {
      jest.useRealTimers();
    });

    it('gives up, saying the image may have been uploaded anyway', async () => {
      const outcome = upload();

      jest.advanceTimersByTime(uploadIdleTimeoutMs);

      await expect(outcome).resolves.toEqual({
        kind: 'failed',
        message: messages.timedOut
      });
      expect(aborted).toBe(true);
    });

    it('waits again from each progress of the upload', async () => {
      let isSettled = false;
      const outcome = upload().then((result) => {
        isSettled = true;

        return result;
      });

      jest.advanceTimersByTime(uploadIdleTimeoutMs - 1000);
      sendProgress();
      jest.advanceTimersByTime(uploadIdleTimeoutMs - 1000);
      await Promise.resolve();
      expect(isSettled).toBe(false);
      expect(aborted).toBe(false);

      jest.advanceTimersByTime(1000);

      await expect(outcome).resolves.toEqual({
        kind: 'failed',
        message: messages.timedOut
      });
    });
  });
});
