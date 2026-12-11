import { spawn } from 'child_process';

export interface ExecOnHostProps {
  command: string;
  failOnNonZeroExit?: boolean;
  timeout?: number;
}

export interface ExecOnHostResult {
  exitCode: number;
  stderr: string;
  stdout: string;
}

const killGracePeriod = 2000;
const killWaitPeriod = 1000;

// Node task replacing cy.exec, removed in Cypress 16.
export const execOnHost = ({
  command,
  failOnNonZeroExit = true,
  timeout = 0
}: ExecOnHostProps): Promise<ExecOnHostResult> =>
  new Promise((resolve, reject) => {
    // Own process group, so a timeout also stops the processes the command starts.
    const child = spawn('/bin/bash', ['-c', command], { detached: true });
    let stdout = '';
    let stderr = '';
    let timedOut = false;

    child.stdout.setEncoding('utf8');
    child.stderr.setEncoding('utf8');
    child.stdout.on('data', (chunk) => {
      stdout += chunk;
    });
    child.stderr.on('data', (chunk) => {
      stderr += chunk;
    });

    const signalGroup = (signal: NodeJS.Signals | 0): boolean => {
      try {
        process.kill(-(child.pid as number), signal);

        return true;
      } catch {
        // The group has already exited.
        return false;
      }
    };

    const waitForGroupExit = (deadline: number): Promise<boolean> =>
      new Promise((done) => {
        const poll = setInterval(() => {
          const alive = signalGroup(0);
          if (!alive || Date.now() >= deadline) {
            clearInterval(poll);
            done(!alive);
          }
        }, 50);
      });

    // SIGTERM, then SIGKILL after the grace period: resolves once the group is gone.
    const stopGroup = async (): Promise<void> => {
      signalGroup('SIGTERM');
      if (await waitForGroupExit(Date.now() + killGracePeriod)) {
        return;
      }
      signalGroup('SIGKILL');
      await waitForGroupExit(Date.now() + killWaitPeriod);
    };

    let groupStopped: Promise<void> | undefined;
    const timer =
      timeout > 0
        ? setTimeout(() => {
            timedOut = true;
            groupStopped = stopGroup();
          }, timeout)
        : undefined;

    child.on('error', (error) => {
      clearTimeout(timer);
      reject(error);
    });

    child.on('close', (code) => {
      clearTimeout(timer);
      const exitCode = code ?? 1;

      if (timedOut) {
        // Fail only once every process of the group is stopped.
        void (groupStopped ?? Promise.resolve()).then(() =>
          reject(
            new Error(
              `"${command}" was killed after ${timeout}ms\nstdout: ${stdout}\nstderr: ${stderr}`
            )
          )
        );

        return;
      }

      if (exitCode !== 0 && failOnNonZeroExit) {
        reject(
          new Error(
            `"${command}" exited with code ${exitCode}\nstdout: ${stdout}\nstderr: ${stderr}`
          )
        );

        return;
      }

      resolve({ exitCode, stderr, stdout });
    });
  });
