import { exec } from 'child_process';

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

// Node task replacing cy.exec, removed in Cypress 16.
export const execOnHost = ({
  command,
  failOnNonZeroExit = true,
  timeout = 0
}: ExecOnHostProps): Promise<ExecOnHostResult> =>
  new Promise((resolve, reject) => {
    exec(
      command,
      { maxBuffer: 10 * 1024 * 1024, shell: '/bin/bash', timeout },
      (error, stdout, stderr) => {
        const exitCode = error
          ? typeof error.code === 'number'
            ? error.code
            : 1
          : 0;

        if (exitCode !== 0 && failOnNonZeroExit) {
          const reason = error?.killed
            ? `was killed after ${timeout}ms`
            : `exited with code ${exitCode}`;
          reject(
            new Error(
              `"${command}" ${reason}\nstdout: ${stdout}\nstderr: ${stderr}`
            )
          );

          return;
        }

        resolve({ exitCode, stderr, stdout });
      }
    );
  });
