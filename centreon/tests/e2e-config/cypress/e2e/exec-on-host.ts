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

    child.stdout.on('data', (chunk) => {
      stdout += chunk;
    });
    child.stderr.on('data', (chunk) => {
      stderr += chunk;
    });

    const killGroup = (signal: NodeJS.Signals): void => {
      try {
        process.kill(-(child.pid as number), signal);
      } catch {
        // The group has already exited.
      }
    };

    const timer =
      timeout > 0
        ? setTimeout(() => {
            timedOut = true;
            killGroup('SIGTERM');
            setTimeout(() => killGroup('SIGKILL'), killGracePeriod).unref();
          }, timeout)
        : undefined;

    child.on('error', (error) => {
      clearTimeout(timer);
      reject(error);
    });

    child.on('close', (code) => {
      clearTimeout(timer);
      const exitCode = code ?? 1;

      if (timedOut || (exitCode !== 0 && failOnNonZeroExit)) {
        const reason = timedOut
          ? `was killed after ${timeout}ms`
          : `exited with code ${exitCode}`;
        reject(
          new Error(`"${command}" ${reason}\nstdout: ${stdout}\nstderr: ${stderr}`)
        );

        return;
      }

      resolve({ exitCode, stderr, stdout });
    });
  });
